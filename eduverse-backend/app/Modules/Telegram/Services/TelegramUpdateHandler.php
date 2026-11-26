<?php

namespace App\Modules\Telegram\Services;

use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramLinkToken;
use App\Modules\Telegram\Models\TenantTelegramBot;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Botga kelgan xabarni qayta ishlaydi (webhook ham, lokal polling ham shu yerdan o'tadi).
 * Hozircha faqat /start <token> — foydalanuvchi hisobini shu botga bog'lash.
 */
class TelegramUpdateHandler
{
    public function handle(array $update, ?TenantTelegramBot $bot, TelegramBot $client): void
    {
        $chatId = data_get($update, 'message.chat.id');
        $text = trim((string) data_get($update, 'message.text', ''));

        // Faqat shaxsiy chatlar: guruhga qo'shilgan bot hech kimni bog'lamaydi.
        if (! $chatId || data_get($update, 'message.chat.type', 'private') !== 'private' || ! str_starts_with($text, '/start')) {
            return;
        }

        $token = trim(substr($text, strlen('/start')));
        $center = $bot?->tenant?->name ?? 'EDUVERSE';
        $reply = $token === ''
            ? "Assalomu alaykum! Bu {$center} boti. Hisobingizni bog'lash uchun EDUVERSE saytidagi «Telegramni ulash» tugmasini bosing."
            : $this->link((string) $chatId, $token, data_get($update, 'message.from.username'), $bot, $center);

        try {
            $client->sendMessage((string) $chatId, $reply);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Baza drayveriga qarab tenant_id satr bo'lib kelishi mumkin — qat'iy solishtirish uchun. */
    private function intOrNull(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function link(string $chatId, string $token, ?string $username, ?TenantTelegramBot $bot, string $center): string
    {
        return DB::transaction(function () use ($chatId, $token, $username, $bot, $center) {
            $link = TelegramLinkToken::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            // Token boshqa bot uchun berilgan bo'lsa ham rad etiladi.
            if (! $link || $link->used_at || $link->expires_at->isPast() || $this->intOrNull($link->tenant_id) !== $this->intOrNull($bot?->tenant_id)) {
                return '❌ Havola eskirgan yoki noto\'g\'ri. Saytda yangi havola oling.';
            }

            $link->forceFill(['used_at' => now()])->save();
            $key = TelegramAccount::keyFor($bot?->tenant_id);

            TelegramAccount::where('bot_key', $key)->where('chat_id', $chatId)->where('user_id', '!=', $link->user_id)->delete();
            TelegramAccount::updateOrCreate(
                ['user_id' => $link->user_id, 'bot_key' => $key],
                ['tenant_id' => $bot?->tenant_id, 'chat_id' => $chatId, 'username' => $username, 'linked_at' => now(), 'blocked_at' => null],
            );

            return "✅ Hisobingiz {$center} botiga ulandi! Endi darslar, davomat, to'lovlar va farzandingiz natijalari haqidagi xabarlarni shu yerda olasiz.";
        });
    }
}
