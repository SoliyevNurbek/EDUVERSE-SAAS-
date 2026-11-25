<?php

namespace App\Modules\Telegram\Services;

use App\Models\User;
use App\Modules\Telegram\Jobs\SendTelegramMessage;
use App\Modules\Telegram\Models\TelegramMessage;

/**
 * Foydalanuvchiga Telegram xabarini navbat orqali yuboradi. Bir xil idempotency kaliti
 * bilan xabar ikki marta yuborilmaydi.
 */
class TelegramNotifier
{
    public function notify(User $user, string $text, string $idempotencyKey): void
    {
        $account = $user->telegramAccount;

        if (! $account) {
            return;
        }

        $message = TelegramMessage::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            ['user_id' => $user->id, 'chat_id' => $account->chat_id, 'text' => $text, 'status' => 'queued'],
        );

        if ($message->wasRecentlyCreated) {
            SendTelegramMessage::dispatch($message->id)->afterCommit();
        }
    }
}
