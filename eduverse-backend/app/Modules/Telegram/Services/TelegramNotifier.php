<?php

namespace App\Modules\Telegram\Services;

use App\Models\User;
use App\Modules\Telegram\Jobs\SendTelegramMessage;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Foydalanuvchiga Telegram xabarini navbat orqali yuboradi.
 * Xabar markazga tegishli bo'lsa va markaz o'z botini ulagan bo'lsa — markaz boti orqali,
 * aks holda platforma boti orqali. Bir xil idempotency kaliti bilan xabar ikki marta yuborilmaydi.
 */
class TelegramNotifier
{
    public function __construct(private TelegramBots $bots) {}

    /** @return string|null Xabar qo'yilgan bot kaliti; foydalanuvchi Telegramga ulanmagan bo'lsa null. */
    public function notify(User $user, string $text, string $idempotencyKey, Tenant|int|null $tenant = null): ?string
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->id : $tenant;
        // Botni bloklagan ulanishlarga yubormaymiz (qayta ulanganda blocked_at tozalanadi).
        $accounts = $user->telegramAccounts()->whereNull('blocked_at')->get()->keyBy('bot_key');

        $account = null;
        if ($tenantId && $this->bots->activeForTenant($tenantId)) {
            $account = $accounts->get(TelegramAccount::keyFor($tenantId));
        }
        $account ??= $accounts->get(TelegramAccount::PLATFORM);

        if (! $account) {
            return null;
        }

        $message = TelegramMessage::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'user_id' => $user->id,
                'tenant_id' => $tenantId,
                'bot_key' => $account->bot_key,
                'chat_id' => $account->chat_id,
                'text' => $text,
                'status' => 'queued',
            ],
        );

        if ($message->wasRecentlyCreated) {
            SendTelegramMessage::dispatch($message->id)->afterCommit();
        }

        return $message->bot_key;
    }
}
