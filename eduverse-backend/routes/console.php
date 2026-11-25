<?php

use App\Modules\Telegram\Services\TelegramBot;
use Illuminate\Support\Facades\Artisan;

Artisan::command('telegram:webhook {url? : Ommaviy HTTPS manzil, masalan https://api.example.uz}', function (TelegramBot $bot) {
    $base = rtrim($this->argument('url') ?: config('app.url'), '/');
    $secret = (string) config('services.telegram.webhook_secret');

    if (! $bot->isConfigured() || $secret === '') {
        $this->error('Avval .env da TELEGRAM_BOT_TOKEN va TELEGRAM_WEBHOOK_SECRET ni to\'ldiring.');

        return 1;
    }

    if (! str_starts_with($base, 'https://')) {
        $this->error('Telegram faqat HTTPS manzilni qabul qiladi (lokalda ngrok yoki cloudflared ishlating).');

        return 1;
    }

    $bot->setWebhook($base.'/api/v1/webhooks/telegram', $secret);
    $this->info('Webhook o\'rnatildi: '.$base.'/api/v1/webhooks/telegram');

    return 0;
})->purpose('Telegram bot webhookini o\'rnatish');
