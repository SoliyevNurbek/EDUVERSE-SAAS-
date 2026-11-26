<?php

namespace App\Modules\Telegram\Jobs;

use App\Models\User;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Telegram\Services\TelegramApiException;
use App\Modules\Telegram\Services\TelegramBots;
use App\Modules\Tenancy\Models\Tenant;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Bitta Telegram xabarini yuboradi.
 *  - vaqtinchalik xato (tarmoq, 5xx) → backoff bilan qayta urinish, jami `maxExceptions` marta;
 *  - 429 (juda ko'p so'rov) → Telegram aytgan vaqtdan keyin qayta, xato sifatida hisoblanmaydi;
 *  - foydalanuvchi botni bloklagan / chat yo'q → `undeliverable`, ulanish bloklangan deb belgilanadi
 *    va emaili tasdiqlangan bo'lsa xabar email orqali yuboriladi.
 * Har bir bot uchun yuborish tezligi cheklangan (`telegram` limiter, AppServiceProvider).
 */
class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public const FINAL_STATUSES = ['sent', 'undeliverable', 'skipped'];

    public int $maxExceptions = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $messageId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function middleware(): array
    {
        return [new RateLimited('telegram')];
    }

    /** Limiter kaliti: har bir botning o'z limiti bor. */
    public function botKey(): string
    {
        return TelegramMessage::whereKey($this->messageId)->value('bot_key') ?? TelegramAccount::PLATFORM;
    }

    public function handle(TelegramBots $bots): void
    {
        $message = TelegramMessage::find($this->messageId);

        if (! $message || in_array($message->status, self::FINAL_STATUSES, true)) {
            return;
        }

        $client = $bots->client($message->bot_key ?? TelegramAccount::PLATFORM);

        if (! $client) {
            Log::info('Telegram (bot sozlanmagan, xabar yuborilmadi)', ['bot' => $message->bot_key, 'chat_id' => $message->chat_id]);
            $message->update(['status' => 'skipped', 'error' => 'Bot sozlanmagan yoki uzilgan']);

            return;
        }

        $message->forceFill(['attempts' => $message->attempts + 1, 'last_attempt_at' => now()])->save();

        try {
            $client->sendMessage($message->chat_id, $message->text);
            $message->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (TelegramApiException $e) {
            if ($e->isRateLimited()) {
                $message->update(['status' => 'retrying', 'error' => mb_substr($e->getMessage(), 0, 500)]);
                $this->release(max(1, $e->retryAfter ?? 30));

                return;
            }

            if ($e->isPermanent()) {
                $this->markUndeliverable($message, $e->getMessage());

                return;
            }

            $this->retryLater($message, $e);
        } catch (Throwable $e) {
            $this->retryLater($message, $e);
        }
    }

    /** Barcha urinishlar tugadi. */
    public function failed(?Throwable $e): void
    {
        TelegramMessage::whereKey($this->messageId)
            ->whereNotIn('status', self::FINAL_STATUSES)
            ->update(['status' => 'failed', 'error' => mb_substr($e?->getMessage() ?? 'Urinishlar tugadi', 0, 500), 'updated_at' => now()]);
    }

    private function retryLater(TelegramMessage $message, Throwable $e): void
    {
        $message->update(['status' => 'retrying', 'error' => mb_substr($e->getMessage(), 0, 500)]);

        throw $e;
    }

    private function markUndeliverable(TelegramMessage $message, string $error): void
    {
        $message->update(['status' => 'undeliverable', 'error' => mb_substr($error, 0, 500)]);

        // Foydalanuvchi qayta ulanmaguncha bu chatga boshqa xabar yubormaymiz.
        TelegramAccount::where('bot_key', $message->bot_key)
            ->where('chat_id', $message->chat_id)
            ->whereNull('blocked_at')
            ->update(['blocked_at' => now()]);

        $user = $message->user_id ? User::find($message->user_id) : null;

        if ($user && config('eduverse.notifications.email_fallback') && $user->email && $user->email_verified_at) {
            $sender = $message->tenant_id ? Tenant::whereKey($message->tenant_id)->value('name') : null;
            Mail::to($user->email)->queue(new NotificationMail($message->text, $sender ?? 'EDUVERSE'));
        }
    }
}
