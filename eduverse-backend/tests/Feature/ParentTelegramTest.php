<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Telegram\Jobs\SendTelegramMessage;
use App\Modules\Telegram\Models\TelegramLinkToken;
use Illuminate\Support\Facades\Queue;

class ParentTelegramTest extends EduverseTestCase
{
    public function test_parent_link_requires_child_consent(): void
    {
        $parent = User::factory()->create();
        $child = User::factory()->create(['email' => 'bola@example.com']);

        $this->actingAs($parent)->postJson('/api/v1/parent/children/link-requests', [
            'email' => 'bola@example.com',
            'relationship' => 'ona',
        ])->assertAccepted();

        // Mavjud bo'lmagan raqamga ham bir xil javob (hisob borligini oshkor qilmaymiz).
        $this->postJson('/api/v1/parent/children/link-requests', ['email' => 'yoq@example.com', 'relationship' => 'ota'])
            ->assertAccepted();

        $link = $this->getJson('/api/v1/parent/children')->assertOk()->assertJsonPath('data.0.status', 'pending')->json('data.0.id');
        $this->getJson("/api/v1/parent/children/{$link}/progress")->assertNotFound();

        // Boshqa foydalanuvchi so'rovni tasdiqlay olmaydi.
        $this->actingAs(User::factory()->create())->postJson("/api/v1/student/parent-requests/{$link}", ['decision' => 'accept'])
            ->assertNotFound();

        $this->actingAs($child)->postJson("/api/v1/student/parent-requests/{$link}", ['decision' => 'accept'])->assertOk();

        $this->actingAs($parent)->getJson("/api/v1/parent/children/{$link}/progress")
            ->assertOk()
            ->assertJsonPath('data.child.email', 'bola@example.com');
    }

    public function test_telegram_linking_via_webhook_and_notifications(): void
    {
        config(['services.telegram.webhook_secret' => 'maxfiy', 'services.telegram.bot_username' => 'eduverse_bot']);

        $user = User::factory()->create();
        $token = $this->actingAs($user)->postJson('/api/v1/telegram/link-tokens')
            ->assertOk()
            ->assertJsonPath('data.deep_link', fn ($v) => str_starts_with($v, 'https://t.me/eduverse_bot?start='))
            ->json('data.token');

        $update = ['message' => ['chat' => ['id' => 5551234], 'from' => ['username' => 'jasur'], 'text' => "/start {$token}"]];

        $this->postJson('/api/v1/webhooks/telegram', $update)->assertForbidden();
        $this->postJson('/api/v1/webhooks/telegram', $update, ['X-Telegram-Bot-Api-Secret-Token' => 'maxfiy'])->assertOk();

        $this->getJson('/api/v1/telegram/account')->assertJsonPath('data.linked', true)->assertJsonPath('data.username', 'jasur');
        $this->assertNotNull(TelegramLinkToken::first()->used_at);

        $tenant = $this->tenant();
        $course = $this->publishedCourse($tenant, $this->member($tenant, User::ROLE_TEACHER));
        $this->actingAs($user)->postJson("/api/v1/courses/{$course->uuid}/enroll")->assertCreated();

        Queue::assertPushed(SendTelegramMessage::class, 1);
    }
}
