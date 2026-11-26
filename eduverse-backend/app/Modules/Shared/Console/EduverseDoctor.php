<?php

namespace App\Modules\Shared\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Ishga tushirishdan oldingi tekshiruv: xavfli sozlamalar (FAIL) va yetishmayotgan
 * integratsiyalar (WARN). Production'da FAIL bo'lsa buyruq 1 qaytaradi — deploy to'xtatilishi kerak.
 */
class EduverseDoctor extends Command
{
    protected $signature = 'eduverse:doctor';

    protected $description = 'EDUVERSE sozlamalari va integratsiyalarini tekshirish (deploydan oldin)';

    /** @var list<array{string, string, string}> */
    private array $rows = [];

    public function handle(): int
    {
        $prod = app()->environment('production');

        // Xavfsizlik
        $this->check('APP_KEY o\'rnatilgan', filled(config('app.key')), 'php artisan key:generate');
        $this->check('APP_DEBUG o\'chiq', ! config('app.debug'), 'APP_DEBUG=false (xato tafsilotlari foydalanuvchiga ko\'rinadi)', $prod);
        $this->check('Tasdiqlash kodlari API\'da yashirin', ! config('eduverse.auth.expose_codes'), 'AUTH_EXPOSE_CODES=false', $prod);
        $this->check('APP_URL https', str_starts_with((string) config('app.url'), 'https://'), 'APP_URL=https://... (Telegram webhook va xavfsiz cookie uchun)', $prod);
        $this->check('FRONTEND_URL https', str_starts_with((string) config('eduverse.frontend_url'), 'https://'), 'FRONTEND_URL=https://...', $prod);

        // Infratuzilma
        $this->check('Ma\'lumotlar bazasi ulanadi', $this->databaseWorks(), 'DB_* sozlamalarini tekshiring', true);
        $this->check('Navbat sinxron emas', config('queue.default') !== 'sync', 'QUEUE_CONNECTION=database yoki redis', $prod);
        $this->check('Chek fayllari diski yoziladi', $this->diskWritable(), 'storage/ papkasiga yozish huquqi', true);

        if ($this->tableExists('jobs')) {
            $stale = DB::table('jobs')->where('created_at', '<', now()->subMinutes(10)->getTimestamp())->count();
            $this->check('Navbat ishlovchisi ishlayapti', $stale === 0, "{$stale} ta ish 10 daqiqadan beri kutmoqda — php artisan queue:work ishga tushiring");
        }
        if ($this->tableExists('failed_jobs')) {
            $failed = DB::table('failed_jobs')->count();
            $this->check('Muvaffaqiyatsiz ishlar yo\'q', $failed === 0, "{$failed} ta — php artisan queue:failed / queue:retry all");
        }

        // Integratsiyalar
        $mailer = (string) config('mail.default');
        $this->check('Email haqiqatan yuboriladi', ! in_array($mailer, ['log', 'array'], true), "MAIL_MAILER={$mailer} — kodlar faqat log'ga yoziladi; SMTP sozlang", $prod);
        $this->check('Email jo\'natuvchi manzili', ! str_ends_with((string) config('mail.from.address'), '@example.com'), 'MAIL_FROM_ADDRESS=noreply@sizning-domen.uz', $prod);
        $this->check('ffmpeg (shaxsiy video)', $this->ffmpegWorks(), 'apt install ffmpeg yoki VIDEO_FFMPEG_BIN / VIDEO_FFPROBE_BIN');
        $this->check('Video segmentlarini nginx beradi', filled(config('eduverse.video.x_accel_prefix')), 'VIDEO_X_ACCEL_PREFIX=/_protected_video (aks holda har segment PHP orqali)');
        $this->check('Google orqali kirish', filled(config('services.google.client_id')), 'GOOGLE_CLIENT_ID (Google Cloud → OAuth Web client)');
        $this->check('Platforma Telegram boti', filled(config('services.telegram.bot_token')) && filled(config('services.telegram.bot_username')), 'TELEGRAM_BOT_TOKEN va TELEGRAM_BOT_USERNAME');
        $this->check('Telegram webhook kaliti', filled(config('services.telegram.webhook_secret')), 'TELEGRAM_WEBHOOK_SECRET (tasodifiy 32+ belgi)');

        $this->table(['Holat', 'Tekshiruv', 'Nima qilish kerak'], $this->rows);

        $fails = count(array_filter($this->rows, fn ($r) => str_contains($r[0], 'FAIL')));
        $warns = count(array_filter($this->rows, fn ($r) => str_contains($r[0], 'WARN')));
        $this->line('Muhit: '.app()->environment()." · FAIL: {$fails} · WARN: {$warns}");

        return $fails > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** $critical=true bo'lsa muvaffaqiyatsizlik FAIL, aks holda WARN. */
    private function check(string $label, bool $ok, string $fix, bool $critical = false): void
    {
        $this->rows[] = $ok
            ? ['<fg=green>OK</>', $label, '']
            : [$critical ? '<fg=red>FAIL</>' : '<fg=yellow>WARN</>', $label, $fix];
    }

    private function ffmpegWorks(): bool
    {
        foreach (['ffmpeg', 'ffprobe'] as $bin) {
            try {
                if (! Process::timeout(10)->run([config("eduverse.video.{$bin}"), '-version'])->successful()) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    private function databaseWorks(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            return DB::getSchemaBuilder()->hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    private function diskWritable(): bool
    {
        try {
            $disk = Storage::disk(config('eduverse.payments.receipt_disk'));
            $probe = '.doctor-'.bin2hex(random_bytes(4));
            $disk->put($probe, 'ok');
            $disk->delete($probe);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
