<?php

namespace App\Modules\Telegram\Services;

use App\Modules\Telegram\Models\TenantTelegramBot;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Telegram Bot API mijozi. Argumentsiz yaratilsa — platforma boti (TELEGRAM_BOT_TOKEN),
 * forTenant() bilan — markazning o'z boti.
 */
class TelegramBot
{
    public function __construct(private ?string $token = null, private ?string $botUsername = null) {}

    public static function forTenant(TenantTelegramBot $bot): self
    {
        return new self($bot->bot_token, $bot->bot_username);
    }

    public static function withToken(string $token): self
    {
        return new self($token);
    }

    public function isConfigured(): bool
    {
        return filled($this->token());
    }

    public function username(): ?string
    {
        return $this->botUsername ?? (config('services.telegram.bot_username') ?: null);
    }

    /** @return array{id: int, username: string, first_name?: string} */
    public function getMe(): array
    {
        return $this->call('getMe', []);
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
            'drop_pending_updates' => true,
        ]);
    }

    public function deleteWebhook(): void
    {
        $this->call('deleteWebhook', ['drop_pending_updates' => false]);
    }

    /** @return list<array> */
    public function getUpdates(int $offset, int $timeout = 0): array
    {
        return array_values($this->call('getUpdates', [
            'offset' => $offset,
            'timeout' => $timeout,
            'allowed_updates' => ['message'],
        ], $timeout + 10));
    }

    private function token(): ?string
    {
        return $this->token ?? (config('services.telegram.bot_token') ?: null);
    }

    private function call(string $method, array $payload, int $timeout = 15): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Telegram bot tokeni sozlanmagan.');
        }

        $response = Http::timeout($timeout)->post('https://api.telegram.org/bot'.$this->token().'/'.$method, $payload);

        if (! $response->successful() || $response->json('ok') !== true) {
            $retryAfter = $response->json('parameters.retry_after');

            throw new TelegramApiException(
                (string) ($response->json('description') ?? $response->status()),
                (int) ($response->json('error_code') ?? $response->status()),
                $retryAfter !== null ? (int) $retryAfter : null,
            );
        }

        return (array) $response->json('result');
    }
}
