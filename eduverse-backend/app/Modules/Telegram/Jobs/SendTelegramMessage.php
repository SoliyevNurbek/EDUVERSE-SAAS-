<?php

namespace App\Modules\Telegram\Jobs;

use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Telegram\Services\TelegramBots;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public int $messageId) {}

    public function handle(TelegramBots $bots): void
    {
        $message = TelegramMessage::find($this->messageId);

        if (! $message || $message->status === 'sent') {
            return;
        }

        $client = $bots->client($message->bot_key ?? 'platform');

        if (! $client) {
            Log::info('Telegram (bot sozlanmagan, xabar yuborilmadi)', ['bot' => $message->bot_key, 'chat_id' => $message->chat_id, 'text' => $message->text]);
            $message->update(['status' => 'skipped', 'error' => 'Bot sozlanmagan yoki uzilgan']);

            return;
        }

        try {
            $client->sendMessage($message->chat_id, $message->text);
            $message->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);

            // Foydalanuvchi botni bloklagan bo'lsa qayta urinish befoyda.
            if (str_contains($e->getMessage(), 'blocked by the user') || str_contains($e->getMessage(), 'chat not found')) {
                return;
            }

            throw $e;
        }
    }
}
