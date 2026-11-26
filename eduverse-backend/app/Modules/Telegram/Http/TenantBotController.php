<?php

namespace App\Modules\Telegram\Http;

use App\Http\Controllers\Controller;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Telegram\Models\TenantTelegramBot;
use App\Modules\Telegram\Services\TelegramBot;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Markaz administratori o'z Telegram botini ulaydi (@BotFather tokeni).
 * O'quvchi va ota-onalarga markaz xabarlari shu bot orqali boradi.
 */
class TenantBotController extends Controller
{
    public function show(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        return response()->json(['data' => $this->present($tenant, $request)]);
    }

    public function connect(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $token = trim($request->validate([
            'token' => ['required', 'string', 'max:100', 'regex:/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/'],
        ], ['token.regex' => 'Token formati noto\'g\'ri. @BotFather bergan tokenni to\'liq nusxalang (123456:ABC...).'])['token']);

        $client = TelegramBot::withToken($token);

        try {
            $me = $client->getMe();
        } catch (Throwable) {
            throw ValidationException::withMessages(['token' => 'Telegram bu tokenni qabul qilmadi. Tokenni tekshiring yoki @BotFather da yangisini oling.']);
        }

        $taken = TenantTelegramBot::where('bot_telegram_id', $me['id'])->where('tenant_id', '!=', $tenant->id)->exists();
        if ($taken) {
            throw ValidationException::withMessages(['token' => 'Bu bot boshqa markazga ulangan. Har bir markaz uchun alohida bot yarating.']);
        }

        $bot = TenantTelegramBot::firstOrNew(['tenant_id' => $tenant->id]);
        $botChanged = $bot->exists && $bot->bot_telegram_id !== (int) $me['id'];

        $bot->fill([
            'bot_token' => $token,
            'bot_telegram_id' => (int) $me['id'],
            'bot_username' => (string) $me['username'],
            'bot_name' => $me['first_name'] ?? null,
            'webhook_secret' => $bot->webhook_secret ?? Str::random(48),
            'status' => TenantTelegramBot::STATUS_ACTIVE,
            'last_error' => null,
            'connected_by_user_id' => $request->user()->id,
            'connected_at' => now(),
        ]);

        if ($botChanged) {
            $bot->update_offset = 0;
        }

        $bot->delivery_mode = $this->configureDelivery($bot, $client);

        DB::transaction(function () use ($bot, $botChanged, $tenant) {
            $bot->save();

            // Bot almashtirilsa eski botdagi chatlar yaroqsiz — qayta ulash kerak.
            if ($botChanged) {
                TelegramAccount::where('bot_key', TelegramAccount::keyFor($tenant->id))->delete();
            }
        });

        return response()->json([
            'data' => $this->present($tenant, $request),
            'message' => "@{$bot->bot_username} ulandi. Endi o'quvchi va ota-onalar o'z kabinetidan shu botga ulanishadi.",
        ]);
    }

    /** Admin o'zi botga ulangan bo'lsa — sinov xabari yuboriladi. */
    public function test(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $bot = TenantTelegramBot::where('tenant_id', $tenant->id)->firstOrFail();
        $account = $request->user()->telegramAccounts()->where('bot_key', $bot->botKey())->first();

        if (! $account) {
            throw ValidationException::withMessages(['bot' => 'Avval o\'zingiz botga ulaning (pastdagi «Botga o\'zimni ulash» tugmasi), keyin sinov xabarini yuboring.']);
        }

        try {
            TelegramBot::forTenant($bot)->sendMessage($account->chat_id, "✅ Sinov xabari: {$tenant->name} boti EDUVERSE bilan to'g'ri ishlayapti.");
            $bot->update(['status' => TenantTelegramBot::STATUS_ACTIVE, 'last_error' => null]);
        } catch (Throwable $e) {
            // Faqat token bekor qilingan bo'lsa bot o'chiriladi; vaqtinchalik xato holatni o'zgartirmaydi.
            $bot->update([
                'status' => TenantTelegramBot::isRevokedTokenError($e) ? TenantTelegramBot::STATUS_ERROR : $bot->status,
                'last_error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            throw ValidationException::withMessages(['bot' => 'Xabar yuborilmadi: '.$e->getMessage()]);
        }

        return response()->json(['message' => 'Sinov xabari Telegramingizga yuborildi.']);
    }

    public function disconnect(Request $request, Tenant $tenant): JsonResponse
    {
        TenantAccess::requireAdmin($request->user(), $tenant);

        $bot = TenantTelegramBot::where('tenant_id', $tenant->id)->firstOrFail();

        try {
            TelegramBot::forTenant($bot)->deleteWebhook();
        } catch (Throwable) {
            // token allaqachon bekor qilingan bo'lishi mumkin
        }

        DB::transaction(function () use ($bot, $tenant) {
            TelegramAccount::where('bot_key', TelegramAccount::keyFor($tenant->id))->delete();
            $bot->delete();
        });

        return response()->json(['message' => 'Bot uzildi. Xabarlar endi platforma boti orqali yuboriladi.']);
    }

    /** HTTPS APP_URL bo'lsa webhook, aks holda (lokal) polling — `php artisan telegram:poll`. */
    private function configureDelivery(TenantTelegramBot $bot, TelegramBot $client): string
    {
        $base = rtrim((string) config('app.url'), '/');

        try {
            if (str_starts_with($base, 'https://')) {
                $bot->uuid ??= (string) Str::uuid7();
                $client->setWebhook($base.'/api/v1/webhooks/telegram/bots/'.$bot->uuid, $bot->webhook_secret);

                return 'webhook';
            }

            $client->deleteWebhook();
        } catch (Throwable $e) {
            $bot->last_error = mb_substr($e->getMessage(), 0, 500);
        }

        return 'polling';
    }

    private function present(Tenant $tenant, Request $request): array
    {
        $bot = TenantTelegramBot::where('tenant_id', $tenant->id)->first();

        if (! $bot) {
            return ['connected' => false];
        }

        $key = $bot->botKey();

        return [
            'connected' => true,
            'id' => $bot->uuid,
            'bot_username' => $bot->bot_username,
            'bot_name' => $bot->bot_name,
            'status' => $bot->status,
            'delivery_mode' => $bot->delivery_mode,
            'last_error' => $bot->last_error,
            'connected_at' => $bot->connected_at?->toIso8601String(),
            'linked_users' => TelegramAccount::where('bot_key', $key)->count(),
            'admin_linked' => $request->user()->telegramAccounts()->where('bot_key', $key)->exists(),
            'messages' => [
                'sent' => TelegramMessage::where('bot_key', $key)->where('status', 'sent')->count(),
                'failed' => TelegramMessage::where('bot_key', $key)->where('status', 'failed')->count(),
            ],
        ];
    }
}
