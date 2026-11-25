<?php

namespace App\Modules\Telegram\Jobs;

use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Telegram\Services\TelegramBot;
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

    public function handle(TelegramBot $bot): void
    {
        $message = TelegramMessage::find($this->messageId);

        if (! $message || $message->status === 'sent') {
            return;
        }

        if (! $bot->isConfigured()) {
            Log::info('Telegram (bot sozlanmagan, xabar yuborilmadi)', ['chat_id' => $message->chat_id, 'text' => $message->text]);
            $message->update(['status' => 'skipped', 'error' => 'TELEGRAM_BOT_TOKEN sozlanmagan']);

            return;
        }

        try {
            $bot->sendMessage($message->chat_id, $message->text);
            $message->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);

            throw $e;
        }
    }
}
