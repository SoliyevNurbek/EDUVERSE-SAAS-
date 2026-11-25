<?php

namespace App\Modules\Telegram\Http;

use App\Http\Controllers\Controller;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramLinkToken;
use App\Modules\Telegram\Services\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class TelegramController extends Controller
{
    public function createLinkToken(Request $request, TelegramBot $bot): JsonResponse
    {
        $token = Str::random(32);

        TelegramLinkToken::create([
            'user_id' => $request->user()->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(15),
        ]);

        $username = $bot->username();

        return response()->json([
            'data' => [
                'token' => $token,
                'expires_at' => now()->addMinutes(15)->toIso8601String(),
                'deep_link' => $username ? "https://t.me/{$username}?start={$token}" : null,
                'bot_configured' => $bot->isConfigured() && $username !== null,
            ],
            'message' => $username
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

    public function unlink(Request $request): JsonResponse
    {
        $request->user()->telegramAccount()?->delete();

        return response()->json(['message' => 'Telegram hisobi uzildi.']);
    }

    /**
     * Telegram webhook: faqat X-Telegram-Bot-Api-Secret-Token sarlavhasi to'g'ri bo'lsa qabul qilinadi.
     */
    public function webhook(Request $request, TelegramBot $bot): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');

        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $chatId = $request->input('message.chat.id');
        $text = trim((string) $request->input('message.text', ''));

        if (! $chatId || ! str_starts_with($text, '/start')) {
            return response()->json(['ok' => true]);
        }

        $token = trim(substr($text, strlen('/start')));
        $reply = 'Assalomu alaykum! EDUVERSE hisobingizni bog\'lash uchun saytdagi «Telegramni ulash» tugmasini bosing.';

        if ($token !== '') {
            $reply = $this->link((string) $chatId, $token, $request->input('message.from.username'));
        }

        try {
            if ($bot->isConfigured()) {
                $bot->sendMessage((string) $chatId, $reply);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true]);
    }

    private function link(string $chatId, string $token, ?string $username): string
    {
        return DB::transaction(function () use ($chatId, $token, $username) {
            $link = TelegramLinkToken::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if (! $link || $link->used_at || $link->expires_at->isPast()) {
                return '❌ Havola eskirgan yoki noto\'g\'ri. Saytda yangi havola oling.';
            }

            $link->forceFill(['used_at' => now()])->save();

            TelegramAccount::where('chat_id', $chatId)->where('user_id', '!=', $link->user_id)->delete();
            TelegramAccount::updateOrCreate(
                ['user_id' => $link->user_id],
                ['chat_id' => $chatId, 'username' => $username, 'linked_at' => now()],
            );

            return '✅ Hisobingiz ulandi! Endi kurslar, to\'lovlar va farzandingiz natijalari haqida xabarlarni shu yerda olasiz.';
        });
    }
}
