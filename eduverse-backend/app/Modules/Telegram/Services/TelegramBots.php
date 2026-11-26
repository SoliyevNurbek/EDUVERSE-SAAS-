<?php

namespace App\Modules\Telegram\Services;

use App\Models\User;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TenantTelegramBot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Qaysi bot orqali yozish kerakligini aniqlaydi va foydalanuvchi bilan bog'liq markaz botlarini topadi.
 */
class TelegramBots
{
    public function activeForTenant(?int $tenantId): ?TenantTelegramBot
    {
        return $tenantId
            ? TenantTelegramBot::where('tenant_id', $tenantId)->where('status', TenantTelegramBot::STATUS_ACTIVE)->first()
            : null;
    }

    /** bot_key bo'yicha API mijozi; markaz boti uzilgan bo'lsa null. */
    public function client(string $botKey): ?TelegramBot
    {
        if ($botKey === TelegramAccount::PLATFORM) {
            $bot = app(TelegramBot::class);

            return $bot->isConfigured() ? $bot : null;
        }

        $bot = TenantTelegramBot::where('tenant_id', (int) substr($botKey, strlen('tenant:')))->first();

        return $bot ? TelegramBot::forTenant($bot) : null;
    }

    /**
     * Foydalanuvchi bog'liq bo'lgan markazlar: a'zolik, kursga yozilish, guruh,
     * yoki tasdiqlangan farzandi orqali. Faqat shu markazlarning botiga ulanish mumkin.
     *
     * @return Collection<int, int>
     */
    public function relatedTenantIds(User $user): Collection
    {
        $userIds = collect([$user->id])->merge(
            DB::table('parent_child_links')->where('parent_user_id', $user->id)->where('status', 'active')->pluck('child_user_id'),
        );

        return collect()
            ->merge(DB::table('user_tenant_roles')->whereIn('user_id', $userIds)->pluck('tenant_id'))
            ->merge(Enrollment::whereIn('user_id', $userIds)->pluck('tenant_id'))
            ->merge(DB::table('schedule_students')->whereIn('user_id', $userIds)->pluck('tenant_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }
}
