<?php

namespace App\Modules\Telegram\Http;

use App\Http\Controllers\Controller;
use App\Modules\Shared\Present;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramLinkToken;
use App\Modules\Telegram\Models\TenantTelegramBot;
use App\Modules\Telegram\Services\TelegramBot;
use App\Modules\Telegram\Services\TelegramBots;
use App\Modules\Telegram\Services\TelegramUpdateHandler;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TelegramController extends Controller
{
    /**
     * Ulanish havolasi. `tenant` berilsa — shu markazning boti uchun (foydalanuvchi markaz bilan
     * bog'liq bo'lishi shart), aks holda platforma boti uchun.
     */
    public function createLinkToken(Request $request, TelegramBot $platform, TelegramBots $bots): JsonResponse
    {
        $slug = $request->validate(['tenant' => ['nullable', 'string', 'max:60']])['tenant'] ?? null;
        $user = $request->user();
        $bot = null;

        if ($slug) {
            $tenant = Tenant::where('slug', $slug)->firstOrFail();
            $bot = $bots->activeForTenant($tenant->id);
            abort_unless($bot && $bots->relatedTenantIds($user)->contains($tenant->id), 404, 'Bu markazning boti topilmadi.');
        }

        $username = $bot ? $bot->bot_username : $platform->username();
        $configured = $bot !== null || ($platform->isConfigured() && $username !== null);
        $hasLink = $username !== null;
        $token = Str::random(32);

        TelegramLinkToken::create([
            'user_id' => $user->id,
            'tenant_id' => $bot?->tenant_id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(15),
        ]);

        return response()->json([
            'data' => [
                'token' => $token,
                'expires_at' => now()->addMinutes(15)->toIso8601String(),
                'deep_link' => $hasLink ? "https://t.me/{$username}?start={$token}" : null,
                'bot_username' => $username,
                'bot_configured' => $configured,
            ],
            'message' => $hasLink
                ? 'Havolani bosing va botda «Start» tugmasini bosing.'
                : 'Telegram bot hali sozlanmagan (TELEGRAM_BOT_USERNAME).',
        ]);
    }

    public function account(Request $request): JsonResponse
    {
        $account = $request->user()->telegramAccount;

        return response()->json([
            'data' => [
                'linked' => $account !== null,
                'username' => $account?->username,
                'linked_at' => $account?->linked_at?->toIso8601String(),
            ],
        ]);
    }

    /** Foydalanuvchi bog'liq markazlarning ulangan botlari va ulanish holati. */
    public function bots(Request $request, TelegramBots $bots): JsonResponse
    {
        $user = $request->user();
        $linked = $user->telegramAccounts()->get()->keyBy('bot_key');

        $rows = TenantTelegramBot::with('tenant')
            ->whereIn('tenant_id', $bots->relatedTenantIds($user))
            ->where('status', TenantTelegramBot::STATUS_ACTIVE)
            ->get()
            ->map(fn (TenantTelegramBot $b) => [
                'tenant' => Present::tenant($b->tenant),
                'bot_username' => $b->bot_username,
                'linked' => $linked->has($b->botKey()),
                'telegram_username' => $linked->get($b->botKey())?->username,
            ]);

        return response()->json(['data' => $rows->values()]);
    }

    public function unlink(Request $request): JsonResponse
    {
        $slug = $request->query('tenant');
        $key = TelegramAccount::PLATFORM;

        if ($slug) {
            $key = TelegramAccount::keyFor(Tenant::where('slug', $slug)->value('id') ?? -1);
        }

        $request->user()->telegramAccounts()->where('bot_key', $key)->delete();

        return response()->json(['message' => 'Telegram hisobi uzildi.']);
    }

    /** Platforma boti webhooki: faqat X-Telegram-Bot-Api-Secret-Token to'g'ri bo'lsa. */
    public function webhook(Request $request, TelegramBot $bot, TelegramUpdateHandler $handler): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');

        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $handler->handle($request->all(), null, $bot);

        return response()->json(['ok' => true]);
    }

    /** Markaz boti webhooki: har bir botning o'z maxfiy kaliti bor. */
    public function tenantWebhook(Request $request, string $bot, TelegramUpdateHandler $handler): JsonResponse
    {
        $model = TenantTelegramBot::with('tenant')->where('uuid', $bot)->first();

        abort_unless($model && hash_equals((string) $model->webhook_secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $handler->handle($request->all(), $model, TelegramBot::forTenant($model));

        return response()->json(['ok' => true]);
    }
}
