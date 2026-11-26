<?php

namespace App\Providers;

use App\Modules\Identity\Sms\EskizSmsSender;
use App\Modules\Identity\Sms\LogSmsSender;
use App\Modules\Identity\Sms\SmsSender;
use App\Modules\Scheduling\Events\AttendanceMarked;
use App\Modules\Scheduling\Events\SessionCancelled;
use App\Modules\Scheduling\Listeners\SchedulingNotifications;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsSender::class, function () {
            if (config('eduverse.sms.driver') === 'eskiz') {
                $c = config('eduverse.sms.eskiz');

                return new EskizSmsSender($c['base_url'], (string) $c['email'], (string) $c['password'], (string) $c['from']);
            }

            return new LogSmsSender;
        });
    }

    public function boot(): void
    {
        // Modullararo hodisalar: davomat/jadval → Telegram bildirishnomalari.
        Event::listen(AttendanceMarked::class, [SchedulingNotifications::class, 'attendanceMarked']);
        Event::listen(SessionCancelled::class, [SchedulingNotifications::class, 'sessionCancelled']);

        $message = fn () => response()->json(['message' => 'Juda ko\'p urinish. Birozdan keyin qayta urinib ko\'ring.'], 429);

        RateLimiter::for('otp-send', fn (Request $request) => [
            Limit::perMinute(3)->by('ip:'.$request->ip())->response($message),
            Limit::perHour(10)->by('phone:'.preg_replace('/\D+/', '', (string) $request->input('phone')))->response($message),
        ]);

        $email = fn (Request $r) => 'email:'.mb_strtolower((string) $r->input('email'));

        // Email yuboradigan so'rovlar: IP bo'yicha daqiqasiga 5, email bo'yicha soatiga 10.
        RateLimiter::for('auth-email', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip())->response($message),
            Limit::perHour(10)->by($email($request))->response($message),
        ]);

        // Parol tanlashga qarshi: email bo'yicha daqiqasiga 5, IP bo'yicha 20.
        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip())->response($message),
            Limit::perMinute(5)->by($email($request).'|'.$request->ip())->response($message),
            // IP almashtirib bitta hisobga parol tanlashga qarshi.
            Limit::perHour(30)->by($email($request))->response($message),
        ]);

        // Passkey: email yo'q, shuning uchun faqat IP bo'yicha (imzoni taxmin qilib bo'lmaydi — limit DoS'ga qarshi).
        // HLS: har 6 soniyalik segment + playlist; sifat almashganda ko'payadi. Token bo'yicha.
        RateLimiter::for('video', fn (Request $request) => Limit::perMinute(300)->by('video:'.$request->route('token')));

        RateLimiter::for('passkey-login', fn (Request $request) => Limit::perMinute(30)->by('passkey:'.$request->ip())->response($message));

        // Telegram: bitta bot sekundiga ~30 xabar yubora oladi — zaxira bilan 25.
        RateLimiter::for('telegram', fn (object $job) => Limit::perSecond((int) config('eduverse.notifications.telegram_per_second', 25))
            ->by('telegram:'.(method_exists($job, 'botKey') ? $job->botKey() : 'platform')));

        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(10)->by($request->ip())->response($message));
    }
}
