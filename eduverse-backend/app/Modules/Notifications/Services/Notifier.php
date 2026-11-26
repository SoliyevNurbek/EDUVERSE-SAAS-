<?php

namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Telegram\Services\TelegramNotifier;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;

/**
 * Yagona bildirishnoma nuqtasi. Har bir xabar:
 *  1) sayt ichida saqlanadi (qo'ng'iroqcha) — har doim;
 *  2) Telegram orqali yuboriladi (markaz boti yoki platforma boti) — ulangan bo'lsa;
 *  3) Telegram ulanmagan va email tasdiqlangan bo'lsa — email orqali (navbatda).
 * Bir xil idempotency kaliti bilan qayta chaqirish hech narsani takrorlamaydi.
 */
class Notifier
{
    public function __construct(private readonly TelegramNotifier $telegram) {}

    public function notify(User $user, string $text, string $idempotencyKey, Tenant|int|null $tenant = null, bool $emailFallback = true): void
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;

        if (UserNotification::where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        try {
            $notification = UserNotification::create([
                'user_id' => $user->id,
                'tenant_id' => $tenantId,
                'idempotency_key' => $idempotencyKey,
                'body' => $text,
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // parallel chaqiruv allaqachon yozib bo'ldi
        }

        $channels = [];
        $botKey = $this->telegram->notify($user, $text, $idempotencyKey, $tenantId);

        if ($botKey) {
            $channels['telegram'] = $botKey;
        } elseif ($emailFallback && config('eduverse.notifications.email_fallback') && $user->email && $user->email_verified_at) {
            $sender = $tenant instanceof Tenant ? $tenant->name : ($tenantId ? Tenant::whereKey($tenantId)->value('name') : null);
            Mail::to($user->email)->queue(new NotificationMail($text, $sender ?? 'EDUVERSE'));
            $channels['email'] = true;
        }

        $notification->forceFill(['channels' => $channels ?: null])->save();
    }
}
