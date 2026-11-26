<?php

use App\Modules\Parents\Services\WeeklyReports;
use App\Modules\Scheduling\Services\LessonReminders;
use App\Modules\Scheduling\Services\SessionGenerator;
use App\Modules\Telegram\Services\TelegramBot;
use App\Modules\Telegram\Services\TelegramRetrier;
use App\Modules\Video\Models\PlaybackSession;
use App\Modules\Video\Models\VideoAsset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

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

Artisan::command('eduverse:lesson-reminders', function (LessonReminders $reminders) {
    $this->info('Yuborilgan eslatmalar: '.$reminders->send());
})->purpose('Yaqinlashayotgan darslar haqida Telegram eslatma yuborish');

Artisan::command('eduverse:schedules-extend', function (SessionGenerator $generator) {
    $count = 0;
    App\Modules\Scheduling\Models\Schedule::where('status', 'active')->each(function ($schedule) use ($generator, &$count) {
        $generator->sync($schedule);
        $count++;
    });
    $this->info("Yangilangan guruhlar: {$count}");
})->purpose('Faol guruhlar uchun kelgusi darslarni yaratish');

Artisan::command('telegram:retry-failed {--hours=24 : Shu soatdan eski xabarlar olinmaydi}', function (TelegramRetrier $retrier) {
    $this->info("Qayta navbatga qo'yildi: ".$retrier->retry((int) $this->option('hours')));
})->purpose('Yetib bormagan yoki osilib qolgan Telegram xabarlarini qayta yuborish');

Artisan::command('eduverse:weekly-reports {--date= : Shu sana tushgan hafta uchun (YYYY-MM-DD), standart — joriy hafta}', function (WeeklyReports $reports) {
    $date = $this->option('date');
    $reference = $date ? CarbonImmutable::parse($date, config('eduverse.notifications.report_timezone')) : null;
    $this->info('Yuborilgan hisobotlar: '.$reports->send($reference));
})->purpose('Ota-onalarga haftalik hisobot (davomat, baholar, vazifalar)');

Artisan::command('eduverse:video-cleanup', function () {
    $sessions = PlaybackSession::where('expires_at', '<', now()->subDay())->delete();

    // 48 soatdan beri tugallanmagan yuklashlar (bo'laklar diskni egallab turadi).
    $disk = Storage::disk(config('eduverse.video.disk'));
    $abandoned = 0;
    VideoAsset::where('provider', VideoAsset::PROVIDER_PRIVATE)->where('status', VideoAsset::STATUS_UPLOADING)
        ->where('updated_at', '<', now()->subHours(48))
        ->each(function (VideoAsset $video) use ($disk, &$abandoned) {
            File::deleteDirectory($disk->path($video->uploadDir()));
            $video->delete();
            $abandoned++;
        });

    $this->info("Eskirgan sessiyalar: {$sessions}, tashlab ketilgan yuklashlar: {$abandoned}");
})->purpose("Video: eskirgan ko'rish sessiyalari va tugallanmagan yuklashlarni tozalash");

// Production'da cron: * * * * * php artisan schedule:run
Schedule::command('eduverse:lesson-reminders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('eduverse:schedules-extend')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('telegram:retry-failed')->hourly()->withoutOverlapping();
Schedule::command('eduverse:video-cleanup')->dailyAt('04:10')->withoutOverlapping();

if (config('eduverse.notifications.weekly_reports')) {
    Schedule::command('eduverse:weekly-reports')
        ->weeklyOn(0, config('eduverse.notifications.weekly_report_time'))
        ->timezone(config('eduverse.notifications.report_timezone'))
        ->withoutOverlapping();
}
