<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Telegram\Models\TelegramMessage;
use Illuminate\Support\Facades\Mail;

class NotificationsTest extends EduverseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_unlinked_user_gets_in_app_and_email_copy(): void
    {
        $tenant = $this->tenant();
        $user = User::factory()->create();

        app(Notifier::class)->notify($user, "Farzandingiz darsga kelmadi.\nMatematika", 'k1', $tenant);

        $n = UserNotification::firstOrFail();
        $this->assertSame(['email' => true], $n->channels);
        $this->assertSame($tenant->id, $n->tenant_id);
        Mail::assertQueued(NotificationMail::class, fn (NotificationMail $m) => $m->hasTo($user->email) && $m->sender === 'Markaz');
        $this->assertSame(0, TelegramMessage::count());
    }

    public function test_telegram_linked_user_gets_no_email(): void
    {
        $user = User::factory()->create();
        TelegramAccount::create(['user_id' => $user->id, 'bot_key' => 'platform', 'chat_id' => '5', 'linked_at' => now()]);

        app(Notifier::class)->notify($user, 'Salom', 'k2');

        $this->assertSame(['telegram' => 'platform'], UserNotification::first()->channels);
        $this->assertSame(1, TelegramMessage::count());
        Mail::assertNothingQueued();
    }

    public function test_unverified_email_and_disabled_fallback_send_no_email(): void
    {
        $unverified = User::factory()->create(['email_verified_at' => null]);
        $verified = User::factory()->create();
        $notifier = app(Notifier::class);

        $notifier->notify($unverified, 'A', 'k3');
        $notifier->notify($verified, 'B', 'k4', emailFallback: false);

        $this->assertSame(2, UserNotification::count());
        $this->assertNull(UserNotification::where('idempotency_key', 'k3')->value('channels'));
        Mail::assertNothingQueued();
    }

    public function test_same_key_is_delivered_once(): void
    {
        $user = User::factory()->create();
        $notifier = app(Notifier::class);

        $notifier->notify($user, 'Bir marta', 'k5');
        $notifier->notify($user, 'Bir marta', 'k5');

        $this->assertSame(1, UserNotification::count());
        Mail::assertQueuedCount(1);
    }

    public function test_api_lists_and_marks_only_own_notifications(): void
    {
        $tenant = $this->tenant();
        $me = User::factory()->create();
        $other = User::factory()->create();
        $notifier = app(Notifier::class);
        $notifier->notify($me, 'Birinchi', 'm1', $tenant);
        $notifier->notify($me, 'Ikkinchi', 'm2');
        $notifier->notify($other, 'Begona', 'o1');

        $res = $this->actingAs($me)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.unread', 2)
            ->assertJsonPath('data.0.body', 'Ikkinchi')
            ->assertJsonPath('data.1.tenant.slug', 'markaz')
            ->assertJsonMissing(['body' => 'Begona']);

        // Boshqaning bildirishnomasini o'qilgan qilib bo'lmaydi.
        $foreign = UserNotification::where('idempotency_key', 'o1')->value('uuid');
        $this->actingAs($me)->postJson("/api/v1/notifications/{$foreign}/read")->assertOk();
        $this->assertNull(UserNotification::where('idempotency_key', 'o1')->value('read_at'));

        $this->actingAs($me)->postJson('/api/v1/notifications/'.$res->json('data.0.id').'/read')->assertOk();
        $this->actingAs($me)->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 1);

        $this->actingAs($me)->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->actingAs($me)->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);
        $this->assertNull(UserNotification::where('idempotency_key', 'o1')->value('read_at'));

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
    }
}
