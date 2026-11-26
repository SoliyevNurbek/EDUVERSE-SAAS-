<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Telegram\Jobs\SendTelegramMessage;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use App\Modules\Telegram\Services\TelegramBots;
use App\Modules\Telegram\Services\TelegramRetrier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

class TelegramDeliveryTest extends EduverseTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.telegram.bot_token' => '123:abc']);

        $this->user = User::factory()->create(['email_verified_at' => now()]);
        TelegramAccount::create(['user_id' => $this->user->id, 'bot_key' => 'platform', 'chat_id' => '777', 'linked_at' => now()]);
    }

    private function queueMessage(string $key = 'k1'): TelegramMessage
    {
        app(Notifier::class)->notify($this->user, 'Salom', $key);

        return TelegramMessage::where('idempotency_key', $key)->firstOrFail();
    }

    private function runJob(TelegramMessage $message): void
    {
        (new SendTelegramMessage($message->id))->handle(app(TelegramBots::class));
    }

    public function test_successful_send_counts_attempt(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $message = $this->queueMessage();

        $this->runJob($message);

        $message->refresh();
        $this->assertSame('sent', $message->status);
        $this->assertSame(1, $message->attempts);
        Mail::assertNothingQueued();
    }

    public function test_blocked_bot_marks_undeliverable_and_falls_back_to_email(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'], 403)]);
        $message = $this->queueMessage();

        $this->runJob($message); // istisno tashlamaydi — qayta urinish befoyda

        $this->assertSame('undeliverable', $message->refresh()->status);
        $this->assertNotNull(TelegramAccount::first()->blocked_at);
        Mail::assertQueued(NotificationMail::class, 1);

        // Keyingi xabar Telegramni chetlab, to'g'ridan-to'g'ri emailga ketadi.
        app(Notifier::class)->notify($this->user, 'Ikkinchi', 'k2');
        $this->assertNull(TelegramMessage::where('idempotency_key', 'k2')->first());
        Mail::assertQueued(NotificationMail::class, 2);
    }

    public function test_rate_limit_is_retried_without_throwing(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests: retry after 5', 'parameters' => ['retry_after' => 5]], 429)]);
        $message = $this->queueMessage();

        $this->runJob($message);

        $this->assertSame('retrying', $message->refresh()->status);
        $this->assertNull(TelegramAccount::first()->blocked_at);
    }

    public function test_transient_error_retries_then_fails_and_retrier_requeues(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 502, 'description' => 'Bad Gateway'], 502)]);
        $message = $this->queueMessage();

        try {
            $this->runJob($message);
            $this->fail('Vaqtinchalik xato qayta urinish uchun istisno tashlashi kerak');
        } catch (RuntimeException) {
        }
        $this->assertSame('retrying', $message->refresh()->status);

        (new SendTelegramMessage($message->id))->failed(new RuntimeException('Urinishlar tugadi'));
        $this->assertSame('failed', $message->refresh()->status);

        Queue::fake();
        $this->assertSame(1, app(TelegramRetrier::class)->retry());
        $this->assertSame('queued', $message->refresh()->status);
        Queue::assertPushed(SendTelegramMessage::class, 1);

        // Bloklangan va yaqinda navbatga qo'yilgan xabarlar qayta qo'yilmaydi.
        $this->assertSame(0, app(TelegramRetrier::class)->retry());
    }

    public function test_relinking_clears_blocked_flag(): void
    {
        config(['services.telegram.webhook_secret' => 'maxfiy']);
        TelegramAccount::query()->update(['blocked_at' => now()]);

        $token = $this->actingAs($this->user)->postJson('/api/v1/telegram/link-tokens')->assertOk()->json('data.token');
        $this->postJson('/api/v1/webhooks/telegram', ['message' => ['chat' => ['id' => 777], 'text' => "/start {$token}"]], ['X-Telegram-Bot-Api-Secret-Token' => 'maxfiy'])
            ->assertOk();

        $this->assertNull(TelegramAccount::first()->blocked_at);
    }
}
