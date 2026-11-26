<?php

use App\Modules\Courses\Http\MarketplaceController;
use App\Modules\Courses\Http\StudioController;
use App\Modules\Identity\Http\AuthController;
use App\Modules\Learning\Http\LearningController;
use App\Modules\Parents\Http\ParentController;
use App\Modules\Payments\Http\PaymentController;
use App\Modules\Payments\Http\Webhooks\ClickWebhookController;
use App\Modules\Payments\Http\Webhooks\PaymeWebhookController;
use App\Modules\Telegram\Http\TelegramController;
use App\Modules\Tenancy\Http\PlatformController;
use App\Modules\Tenancy\Http\TenantAdminController;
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
    Route::post('auth/otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:otp-send');
    Route::post('auth/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');

    // Ommaviy katalog
    Route::get('marketplace/categories', [MarketplaceController::class, 'categories']);
    Route::get('marketplace/courses', [MarketplaceController::class, 'courses']);
    Route::get('marketplace/courses/{course}', [MarketplaceController::class, 'course']);
    Route::get('marketplace/tenants', [MarketplaceController::class, 'tenants']);
    Route::get('marketplace/tenants/{tenant}', [MarketplaceController::class, 'tenant']);

    // Telegram webhook (maxfiy sarlavha bilan himoyalangan)
    // To'lov provayderlari (CLICK_ENABLED / PAYME_ENABLED o'chiq bo'lsa 404)
    Route::post('webhooks/click/prepare', [ClickWebhookController::class, 'prepare'])->middleware('throttle:120,1');
    Route::post('webhooks/click/complete', [ClickWebhookController::class, 'complete'])->middleware('throttle:120,1');
    Route::post('webhooks/payme', PaymeWebhookController::class)->middleware('throttle:120,1');

    Route::post('webhooks/telegram', [TelegramController::class, 'webhook'])->middleware('throttle:120,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('me', [AuthController::class, 'updateMe']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        // O'quvchi
        Route::post('courses/{course}/enroll', [LearningController::class, 'enroll']);
        Route::get('student/courses', [LearningController::class, 'myCourses']);
        Route::get('student/payments', [PaymentController::class, 'mine']);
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

        // Telegram
        Route::post('telegram/link-tokens', [TelegramController::class, 'createLinkToken'])->middleware('throttle:10,1');
        Route::get('telegram/account', [TelegramController::class, 'account']);
        Route::delete('telegram/account', [TelegramController::class, 'unlink']);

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

            Route::get('admin/overview', [TenantAdminController::class, 'overview']);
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
