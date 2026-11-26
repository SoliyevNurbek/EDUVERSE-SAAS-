<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Telegram\Jobs\SendTelegramMessage;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Telegram\Models\TenantTelegramBot;
use App\Modules\Telegram\Services\TelegramBots;
use App\Modules\Telegram\Services\TelegramNotifier;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class TenantTelegramBotTest extends EduverseTestCase
{
    private const TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ';

    private function fakeTelegram(int $botId = 777, string $username = 'bilim_markaz_bot'): void
    {
        Http::fake([
            'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['id' => $botId, 'username' => $username, 'first_name' => 'Bilim']]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
        ]);
    }

    public function test_admin_connects_bot_and_token_is_encrypted_and_hidden(): void
    {
        $this->fakeTelegram();
        $tenant = $this->tenant();
        $admin = $this->member($tenant, User::ROLE_CENTER_ADMIN);
        $teacher = $this->member($tenant, User::ROLE_TEACHER);

        $this->actingAs($teacher)->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])->assertForbidden();
        $this->actingAs($admin)->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => 'notogri'])->assertUnprocessable();

        $res = $this->actingAs($admin)->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])
            ->assertOk()
            ->assertJsonPath('data.bot_username', 'bilim_markaz_bot')
            ->assertJsonPath('data.delivery_mode', 'polling');

        $this->assertStringNotContainsString(self::TOKEN, $res->getContent());
        $raw = TenantTelegramBot::query()->toBase()->value('bot_token');
        $this->assertNotSame(self::TOKEN, $raw);
        $this->assertSame(self::TOKEN, TenantTelegramBot::first()->bot_token);

        // Boshqa markaz shu botni ulay olmaydi.
        $other = $this->tenant('boshqa');
        $this->actingAs($this->member($other, User::ROLE_CENTER_ADMIN))
            ->putJson('/api/v1/t/boshqa/admin/telegram-bot', ['token' => self::TOKEN])->assertUnprocessable();
    }

    public function test_rejected_token_is_not_saved(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);
        $tenant = $this->tenant();

        $this->actingAs($this->member($tenant, User::ROLE_CENTER_ADMIN))
            ->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])->assertUnprocessable();
        $this->assertSame(0, TenantTelegramBot::count());
    }

    public function test_student_links_center_bot_and_notifications_use_it(): void
    {
        Queue::fake();
        $this->fakeTelegram();
        $tenant = $this->tenant();
        $admin = $this->member($tenant, User::ROLE_CENTER_ADMIN);
        $this->actingAs($admin)->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])->assertOk();
        $bot = TenantTelegramBot::first();

        $student = $this->member($tenant, User::ROLE_STUDENT);
        $stranger = User::factory()->create();

        // Markazga aloqasi yo'q foydalanuvchi bu botga ulana olmaydi.
        $this->actingAs($stranger)->postJson('/api/v1/telegram/link-tokens', ['tenant' => 'markaz'])->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/telegram/bots')->assertJsonCount(0, 'data');

        $this->actingAs($student)->getJson('/api/v1/telegram/bots')
            ->assertJsonPath('data.0.bot_username', 'bilim_markaz_bot')->assertJsonPath('data.0.linked', false);

        $link = $this->actingAs($student)->postJson('/api/v1/telegram/link-tokens', ['tenant' => 'markaz'])
            ->assertOk()->assertJsonPath('data.deep_link', fn ($v) => str_starts_with($v, 'https://t.me/bilim_markaz_bot?start='))
            ->json('data.token');

        $update = ['update_id' => 1, 'message' => ['chat' => ['id' => 4242, 'type' => 'private'], 'from' => ['username' => 'jasur'], 'text' => "/start {$link}"]];
        $url = "/api/v1/webhooks/telegram/bots/{$bot->uuid}";

        $this->postJson($url, $update, ['X-Telegram-Bot-Api-Secret-Token' => 'notogri'])->assertForbidden();
        // Platforma webhookiga markaz tokeni yaramaydi.
        config(['services.telegram.webhook_secret' => 'p']);
        $this->postJson('/api/v1/webhooks/telegram', $update, ['X-Telegram-Bot-Api-Secret-Token' => 'p'])->assertOk();
        $this->assertSame(0, TelegramAccount::count());

        $this->postJson($url, $update, ['X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret])->assertOk();
        $this->assertDatabaseHas('telegram_accounts', ['user_id' => $student->id, 'bot_key' => 'tenant:'.$tenant->id, 'chat_id' => '4242']);

        // Platforma botiga ham ulangan bo'lsa — markaz xabari baribir markaz boti orqali.
        TelegramAccount::create(['user_id' => $student->id, 'bot_key' => 'platform', 'chat_id' => '4242', 'linked_at' => now()]);
        $notifier = app(TelegramNotifier::class);
        $notifier->notify($student, 'Markaz xabari', 'k1', $tenant);
        $notifier->notify($student, 'Umumiy xabar', 'k2');

        $this->assertSame('tenant:'.$tenant->id, TelegramMessage::where('idempotency_key', 'k1')->value('bot_key'));
        $this->assertSame('platform', TelegramMessage::where('idempotency_key', 'k2')->value('bot_key'));

        // Yuborish markaz tokeni bilan bo'ladi.
        (new SendTelegramMessage(TelegramMessage::where('idempotency_key', 'k1')->value('id')))->handle(app(TelegramBots::class));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'bot'.self::TOKEN.'/sendMessage') && $r['text'] === 'Markaz xabari');
        $this->assertSame('sent', TelegramMessage::where('idempotency_key', 'k1')->value('status'));

        // Bot uzilsa xabarlar platforma botiga qaytadi.
        $this->actingAs($admin)->deleteJson('/api/v1/t/markaz/admin/telegram-bot')->assertOk();
        $notifier->notify($student, 'Keyingi', 'k3', $tenant);
        $this->assertSame('platform', TelegramMessage::where('idempotency_key', 'k3')->value('bot_key'));
    }

    public function test_transient_error_keeps_bot_active_but_revoked_token_disables_it(): void
    {
        $send = null;
        Http::fake([
            'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 777, 'username' => 'bilim_markaz_bot']]),
            'api.telegram.org/*/sendMessage' => function () use (&$send) {
                return $send;
            },
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
        ]);
        $tenant = $this->tenant();
        $admin = $this->member($tenant, User::ROLE_CENTER_ADMIN);
        $this->actingAs($admin)->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])->assertOk();
        $bot = TenantTelegramBot::first();
        TelegramAccount::create(['user_id' => $admin->id, 'bot_key' => $bot->botKey(), 'tenant_id' => $tenant->id, 'chat_id' => '1', 'linked_at' => now()]);

        // Tarmoq yoki Telegram tomonidagi vaqtinchalik xato — bot faol qoladi.
        $send = Http::response(['ok' => false, 'description' => 'Too Many Requests: retry after 5'], 429);
        $this->actingAs($admin)->postJson('/api/v1/t/markaz/admin/telegram-bot/test')->assertUnprocessable();
        $this->assertSame(TenantTelegramBot::STATUS_ACTIVE, $bot->refresh()->status);

        $send = Http::response(['ok' => false, 'description' => 'Unauthorized'], 401);

        // Token @BotFather da bekor qilingan — bot o'chadi, xabarlar platforma botiga o'tadi.
        $this->actingAs($admin)->postJson('/api/v1/t/markaz/admin/telegram-bot/test')->assertUnprocessable();
        $this->assertSame(TenantTelegramBot::STATUS_ERROR, $bot->refresh()->status);
    }

    public function test_parent_of_enrolled_child_can_link_center_bot(): void
    {
        $this->fakeTelegram();
        $tenant = $this->tenant();
        $this->actingAs($this->member($tenant, User::ROLE_CENTER_ADMIN))
            ->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])->assertOk();

        $child = $this->member($tenant, User::ROLE_STUDENT);
        $parent = User::factory()->create();
        DB::table('parent_child_links')->insert([
            'uuid' => (string) Str::uuid(), 'parent_user_id' => $parent->id, 'child_user_id' => $child->id,
            'relationship' => 'ona', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->postJson('/api/v1/telegram/link-tokens', ['tenant' => 'markaz'])->assertOk();
    }

    public function test_poll_command_links_via_get_updates(): void
    {
        $token = null;
        Http::fake([
            'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 777, 'username' => 'bilim_markaz_bot']]),
            'api.telegram.org/*/getUpdates' => function () use (&$token) {
                return Http::response(['ok' => true, 'result' => [
                    ['update_id' => 50, 'message' => ['chat' => ['id' => 99, 'type' => 'private'], 'text' => "/start {$token}"]],
                ]]);
            },
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
        ]);
        $tenant = $this->tenant();
        $this->actingAs($this->member($tenant, User::ROLE_CENTER_ADMIN))
            ->putJson('/api/v1/t/markaz/admin/telegram-bot', ['token' => self::TOKEN])->assertOk();
        $student = $this->member($tenant, User::ROLE_STUDENT);
        $token = $this->actingAs($student)->postJson('/api/v1/telegram/link-tokens', ['tenant' => 'markaz'])->json('data.token');

        $this->artisan('telegram:poll --once')->assertSuccessful();

        $this->assertDatabaseHas('telegram_accounts', ['user_id' => $student->id, 'bot_key' => 'tenant:'.$tenant->id, 'chat_id' => '99']);
        $this->assertSame(50, TenantTelegramBot::first()->update_offset);
    }
}
