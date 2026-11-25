<?php

namespace App\Modules\Telegram\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramBot
{
    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'));
    }

    public function username(): ?string
    {
        return config('services.telegram.bot_username') ?: null;
    }

    public function sendMessage(string $chatId, string $text): void
    {
        $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'disable_web_page_preview' => true,
        ]);
    }

    public function setWebhook(string $url, string $secret): array
    {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
        ]);
    }

    private function call(string $method, array $payload): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('TELEGRAM_BOT_TOKEN sozlanmagan.');
        }

        $response = Http::timeout(15)->post(
            'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$method,
            $payload,
        );

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram API xatosi: '.($response->json('description') ?? $response->status()));
        }

        return (array) $response->json('result');
    }
}
