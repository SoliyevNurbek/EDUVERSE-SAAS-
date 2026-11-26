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

        RateLimiter::for('otp-verify', fn (Request $request) => Limit::perMinute(10)->by($request->ip())->response($message));
    }
}
