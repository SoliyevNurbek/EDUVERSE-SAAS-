<?php

use App\Modules\Assessment\Http\AssignmentController;
use App\Modules\Assessment\Http\StudentAssignmentController;
use App\Modules\Courses\Http\MarketplaceController;
use App\Modules\Courses\Http\StudioController;
use App\Modules\Identity\Http\AuthController;
use App\Modules\Identity\Http\PasskeyController;
use App\Modules\Learning\Http\LearningController;
use App\Modules\Notifications\Http\NotificationController;
use App\Modules\Parents\Http\ParentController;
use App\Modules\Payments\Http\PaymentController;
use App\Modules\Payments\Http\Webhooks\ClickWebhookController;
use App\Modules\Payments\Http\Webhooks\PaymeWebhookController;
use App\Modules\Scheduling\Http\ScheduleController;
use App\Modules\Scheduling\Http\TimetableController;
use App\Modules\Telegram\Http\TelegramController;
use App\Modules\Telegram\Http\TenantBotController;
use App\Modules\Tenancy\Http\PlatformController;
use App\Modules\Tenancy\Http\TenantAdminController;
use App\Modules\Video\Http\PlaybackController;
use App\Modules\Video\Http\VideoUploadController;
use Illuminate\Support\Facades\Route;

/*
| EDUVERSE API v1. Tenant konteksti faqat /t/{tenant-slug} yo'lidan serverda aniqlanadi.
*/

Route::prefix('v1')->group(function () {
    Route::get('/', fn () => response()->json([
        'name' => config('app.name'),
        'version' => 'v1',
        'status' => 'ishlayapti',
    ]));

    // Kirish (telefon + SMS kod)
    Route::get('auth/config', [AuthController::class, 'config']);
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:auth-email');
    Route::post('auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:otp-verify');
    Route::post('auth/email/resend', [AuthController::class, 'resendCode'])->middleware('throttle:auth-email');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-email');
    Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:otp-verify');
    Route::post('auth/google', [AuthController::class, 'google'])->middleware('throttle:auth-login');
    Route::post('auth/passkey/options', [PasskeyController::class, 'loginOptions'])->middleware('throttle:passkey-login');
    Route::post('auth/passkey/login', [PasskeyController::class, 'login'])->middleware('throttle:passkey-login');
    Route::post('auth/otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:otp-send');
    Route::post('auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');

    // Ommaviy katalog
    Route::get('marketplace/categories', [MarketplaceController::class, 'categories']);
    Route::get('marketplace/courses', [MarketplaceController::class, 'courses']);
    Route::get('marketplace/courses/{course}', [MarketplaceController::class, 'course']);
    Route::get('marketplace/tenants', [MarketplaceController::class, 'tenants']);
    Route::get('marketplace/tenants/{tenant}', [MarketplaceController::class, 'tenant']);

    // Shaxsiy video ko'rish. Sessiya: kirgan foydalanuvchi yoki preview dars (mehmon ham).
    // Playlist/segment/kalit — URL'dagi token bilan (HLS pleyer Authorization header yubormaydi).
    Route::post('lessons/{lesson}/playback', [PlaybackController::class, 'start'])->middleware('throttle:30,1');
    Route::prefix('video/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->middleware('throttle:video')->group(function () {
        Route::get('master.m3u8', [PlaybackController::class, 'master']);
        Route::get('key', [PlaybackController::class, 'key']);
        Route::get('{rendition}/index.m3u8', [PlaybackController::class, 'rendition'])->where('rendition', '\d{3,4}p');
        Route::get('{rendition}/{segment}', [PlaybackController::class, 'segment'])
            ->where(['rendition' => '\d{3,4}p', 'segment' => 'seg-\d{5}\.ts']);
    });
    Route::get('video-posters/{video}', [PlaybackController::class, 'poster'])->name('video.poster')->middleware('signed:relative');

    // Telegram webhook (maxfiy sarlavha bilan himoyalangan)
    // To'lov provayderlari (CLICK_ENABLED / PAYME_ENABLED o'chiq bo'lsa 404)
    Route::post('webhooks/click/prepare', [ClickWebhookController::class, 'prepare'])->middleware('throttle:120,1');
    Route::post('webhooks/click/complete', [ClickWebhookController::class, 'complete'])->middleware('throttle:120,1');
    Route::post('webhooks/payme', PaymeWebhookController::class)->middleware('throttle:120,1');

    Route::post('webhooks/telegram', [TelegramController::class, 'webhook'])->middleware('throttle:120,1');
    Route::post('webhooks/telegram/bots/{bot}', [TelegramController::class, 'tenantWebhook'])->middleware('throttle:240,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('me', [AuthController::class, 'updateMe']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('passkeys', [PasskeyController::class, 'index']);
        Route::post('passkeys/options', [PasskeyController::class, 'registrationOptions'])->middleware('throttle:20,1');
        Route::post('passkeys', [PasskeyController::class, 'store'])->middleware('throttle:20,1');
        Route::patch('passkeys/{passkey}', [PasskeyController::class, 'update']);
        Route::delete('passkeys/{passkey}', [PasskeyController::class, 'destroy']);

        // O'quvchi
        Route::post('courses/{course}/enroll', [LearningController::class, 'enroll']);
        Route::get('student/courses', [LearningController::class, 'myCourses']);
        Route::get('student/payments', [PaymentController::class, 'mine']);
        Route::get('student/timetable', [TimetableController::class, 'myTimetable']);
        Route::get('student/attendance', [TimetableController::class, 'myAttendance']);
        Route::get('parent/children/{link}/timetable', [TimetableController::class, 'childTimetable']);
        Route::get('parent/children/{link}/attendance', [TimetableController::class, 'childAttendance']);
        Route::post('payments/{payment}/receipt', [PaymentController::class, 'uploadReceipt'])->middleware('throttle:20,1');
        Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt']);
        Route::post('payments/{payment}/checkout', [PaymentController::class, 'checkout'])->middleware('throttle:20,1');
        Route::get('student/parent-requests', [ParentController::class, 'incoming']);
        Route::post('student/parent-requests/{link}', [ParentController::class, 'respond']);
        Route::get('lessons/{lesson}', [LearningController::class, 'lesson']);
        Route::post('lessons/{lesson}/progress', [LearningController::class, 'progress'])->middleware('throttle:60,1');

        // Ota-ona
        Route::get('parent/children', [ParentController::class, 'children']);
        Route::post('parent/children/link-requests', [ParentController::class, 'requestLink'])->middleware('throttle:10,1');
        Route::get('parent/children/{link}/progress', [ParentController::class, 'childProgress']);

        // Topshiriqlar (o'quvchi / ota-ona)
        Route::get('student/assignments', [StudentAssignmentController::class, 'mine']);
        Route::get('assignments/{assignment}', [StudentAssignmentController::class, 'show']);
        Route::post('assignments/{assignment}/submit', [StudentAssignmentController::class, 'submit'])->middleware('throttle:30,1');
        Route::get('parent/children/{link}/assignments', [StudentAssignmentController::class, 'child']);

        // Bildirishnomalar (sayt ichida)
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead']);

        // Telegram
        Route::post('telegram/link-tokens', [TelegramController::class, 'createLinkToken'])->middleware('throttle:10,1');
        Route::get('telegram/account', [TelegramController::class, 'account']);
        Route::delete('telegram/account', [TelegramController::class, 'unlink']);
        Route::get('telegram/bots', [TelegramController::class, 'bots']);

        // Tenant (o'quv markazi) ichidagi amallar
        Route::prefix('t/{tenant}')->group(function () {
            Route::get('studio/courses', [StudioController::class, 'index']);
            Route::post('studio/courses', [StudioController::class, 'store']);
            Route::get('studio/courses/{course}', [StudioController::class, 'show']);
            Route::patch('studio/courses/{course}', [StudioController::class, 'update']);
            Route::delete('studio/courses/{course}', [StudioController::class, 'destroy']);
            Route::post('studio/courses/{course}/publish', [StudioController::class, 'publish']);
            Route::post('studio/courses/{course}/unpublish', [StudioController::class, 'unpublish']);
            Route::get('studio/courses/{course}/students', [StudioController::class, 'students']);
            Route::post('studio/courses/{course}/sections', [StudioController::class, 'storeSection']);
            Route::patch('studio/sections/{section}', [StudioController::class, 'updateSection']);
            Route::delete('studio/sections/{section}', [StudioController::class, 'destroySection']);
            Route::post('studio/sections/{section}/lessons', [StudioController::class, 'storeLesson']);
            Route::patch('studio/lessons/{lesson}', [StudioController::class, 'updateLesson']);
            Route::delete('studio/lessons/{lesson}', [StudioController::class, 'destroyLesson']);

            // Shaxsiy video (bo'laklab yuklash → HLS)
            Route::get('studio/videos', [VideoUploadController::class, 'index']);
            Route::post('studio/videos', [VideoUploadController::class, 'store'])->middleware('throttle:20,1');
            Route::get('studio/videos/{video}', [VideoUploadController::class, 'show']);
            Route::post('studio/videos/{video}/chunks/{index}', [VideoUploadController::class, 'chunk'])
                ->whereNumber('index')->middleware('throttle:600,1');
            Route::post('studio/videos/{video}/complete', [VideoUploadController::class, 'complete']);
            Route::post('studio/videos/{video}/retry', [VideoUploadController::class, 'retry']);
            Route::delete('studio/videos/{video}', [VideoUploadController::class, 'destroy']);

            // Jadval va davomat (markaz admini + o'qituvchi)
            Route::get('schedules', [ScheduleController::class, 'index']);
            Route::post('schedules', [ScheduleController::class, 'store']);
            Route::get('schedules/{schedule}', [ScheduleController::class, 'show']);
            Route::patch('schedules/{schedule}', [ScheduleController::class, 'update']);
            Route::delete('schedules/{schedule}', [ScheduleController::class, 'destroy']);
            Route::post('schedules/{schedule}/students', [ScheduleController::class, 'addStudents']);
            Route::delete('schedules/{schedule}/students/{user}', [ScheduleController::class, 'removeStudent']);
            Route::get('schedules/{schedule}/sessions', [ScheduleController::class, 'sessions']);
            Route::post('schedules/{schedule}/sessions', [ScheduleController::class, 'storeSession']);
            Route::get('schedules/{schedule}/attendance-report', [ScheduleController::class, 'report']);
            Route::patch('sessions/{session}', [ScheduleController::class, 'updateSession']);
            Route::get('sessions/{session}/attendance', [ScheduleController::class, 'sessionAttendance']);
            Route::put('sessions/{session}/attendance', [ScheduleController::class, 'markAttendance']);

            // Topshiriqlar: uy vazifasi va test (o'qituvchi + markaz admini)
            Route::get('schedules/{schedule}/assignments', [AssignmentController::class, 'index']);
            Route::post('schedules/{schedule}/assignments', [AssignmentController::class, 'store']);
            Route::get('assignments/{assignment}', [AssignmentController::class, 'show']);
            Route::patch('assignments/{assignment}', [AssignmentController::class, 'update']);
            Route::delete('assignments/{assignment}', [AssignmentController::class, 'destroy']);
            Route::post('assignments/{assignment}/publish', [AssignmentController::class, 'publish']);
            Route::put('submissions/{submission}/grade', [AssignmentController::class, 'grade']);

            Route::get('admin/overview', [TenantAdminController::class, 'overview']);
            Route::get('admin/telegram-bot', [TenantBotController::class, 'show']);
            Route::put('admin/telegram-bot', [TenantBotController::class, 'connect'])->middleware('throttle:10,1');
            Route::post('admin/telegram-bot/test', [TenantBotController::class, 'test'])->middleware('throttle:10,1');
            Route::delete('admin/telegram-bot', [TenantBotController::class, 'disconnect']);
            Route::patch('admin/settings', [TenantAdminController::class, 'updateSettings']);
            Route::get('admin/members', [TenantAdminController::class, 'members']);
            Route::post('admin/members', [TenantAdminController::class, 'addMember']);
            Route::delete('admin/members/{user}/{role}', [TenantAdminController::class, 'removeMember']);
            Route::get('admin/payments', [PaymentController::class, 'index']);
            Route::post('admin/payments/{payment}/confirm', [PaymentController::class, 'confirm']);
            Route::post('admin/payments/{payment}/reject', [PaymentController::class, 'reject']);
        });

        // Platforma administratori
        Route::prefix('platform')->group(function () {
            Route::get('overview', [PlatformController::class, 'overview']);
            Route::get('tenants', [PlatformController::class, 'tenants']);
            Route::post('tenants', [PlatformController::class, 'storeTenant']);
            Route::patch('tenants/{tenant}/status', [PlatformController::class, 'updateTenantStatus']);
        });
    });
});
