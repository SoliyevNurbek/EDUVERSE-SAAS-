<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Models\Passkey;
use App\Modules\Notifications\Models\UserNotification;
use Tests\Support\SoftAuthenticator;

class PasskeyTest extends EduverseTestCase
{
    private const ORIGIN = 'https://eduverse.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['eduverse.frontend_url' => self::ORIGIN, 'eduverse.passkeys.rp_id' => null]);
    }

    private function authenticator(): SoftAuthenticator
    {
        return new SoftAuthenticator(self::ORIGIN, 'eduverse.test');
    }

    private function register(User $user, SoftAuthenticator $device, string $name = 'iPhone'): string
    {
        $start = $this->actingAs($user)->postJson('/api/v1/passkeys/options')->assertOk()->json('data');

        return $this->postJson('/api/v1/passkeys', [
            'challenge_id' => $start['challenge_id'],
            'credential' => $device->create($start['options']),
            'name' => $name,
        ])->assertCreated()->json('data.id');
    }

    /** @return array{0: string, 1: array} challenge_id va options */
    private function loginStart(): array
    {
        $data = $this->postJson('/api/v1/auth/passkey/options')->assertOk()->json('data');

        return [$data['challenge_id'], $data['options']];
    }

    public function test_register_then_sign_in_without_username(): void
    {
        $user = User::factory()->create(['email' => 'jasur@example.com']);
        $device = $this->authenticator();

        $start = $this->actingAs($user)->postJson('/api/v1/passkeys/options')->assertOk()->json('data');
        $this->assertSame('eduverse.test', $start['options']['rp']['id']);
        $this->assertSame('required', $start['options']['authenticatorSelection']['residentKey']);
        $this->assertSame('required', $start['options']['authenticatorSelection']['userVerification']);

        $this->postJson('/api/v1/passkeys', [
            'challenge_id' => $start['challenge_id'], 'credential' => $device->create($start['options']), 'name' => 'iPhone',
        ])->assertCreated()->assertJsonPath('data.name', 'iPhone')->assertJsonMissingPath('data.credential_id');

        $this->assertTrue(UserNotification::where('user_id', $user->id)->where('body', 'like', '%passkey qo\'shildi%')->exists());
        $this->getJson('/api/v1/passkeys')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/me')->assertJsonPath('data.passkeys_count', 1);

        // Kirish: email kiritilmaydi, kalit o'zi foydalanuvchini aytadi.
        $this->app['auth']->forgetGuards();
        [$challengeId, $options] = $this->loginStart();
        $this->assertSame([], $options['allowCredentials'] ?? []);

        $token = $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $challengeId, 'credential' => $device->get($options)])
            ->assertOk()->assertJsonPath('data.user.email', 'jasur@example.com')->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.email', 'jasur@example.com');
        $this->assertNotNull(Passkey::first()->last_used_at);
    }

    public function test_challenge_is_single_use_and_bound_to_purpose(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticator();
        $this->register($user, $device);
        $this->app['auth']->forgetGuards();

        [$challengeId, $options] = $this->loginStart();
        $assertion = $device->get($options);
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $challengeId, 'credential' => $assertion])->assertOk();

        // Xuddi shu javobni qayta yuborish (replay) ishlamaydi.
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $challengeId, 'credential' => $assertion])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge_id');

        // Ro'yxatdan o'tish challenge'i bilan kirib bo'lmaydi.
        $reg = $this->actingAs($user)->postJson('/api/v1/passkeys/options')->json('data');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $reg['challenge_id'], 'credential' => $device->get($reg['options'])])
            ->assertUnprocessable();
    }

    public function test_registration_challenge_belongs_to_the_requesting_user(): void
    {
        $alice = User::factory()->create();
        $mallory = User::factory()->create();
        $start = $this->actingAs($alice)->postJson('/api/v1/passkeys/options')->json('data');

        $this->actingAs($mallory)->postJson('/api/v1/passkeys', [
            'challenge_id' => $start['challenge_id'], 'credential' => $this->authenticator()->create($start['options']),
        ])->assertUnprocessable();
        $this->assertSame(0, Passkey::count());
    }

    public function test_rejects_wrong_origin_rp_signature_user_handle_and_cloned_counter(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        // Fishing sayt (boshqa origin) — ro'yxatdan o'tmaydi.
        $phish = new SoftAuthenticator('https://eduverse-login.example', 'eduverse.test');
        $start = $this->actingAs($user)->postJson('/api/v1/passkeys/options')->json('data');
        $this->postJson('/api/v1/passkeys', ['challenge_id' => $start['challenge_id'], 'credential' => $phish->create($start['options'])])
            ->assertUnprocessable()->assertJsonValidationErrors('credential');

        // Boshqa RP ID uchun yaratilgan kalit.
        $start = $this->postJson('/api/v1/passkeys/options')->json('data');
        $this->postJson('/api/v1/passkeys', [
            'challenge_id' => $start['challenge_id'], 'credential' => $this->authenticator()->create($start['options'], ['rp_id' => 'evil.test']),
        ])->assertUnprocessable();

        $device = $this->authenticator();
        $this->register($user, $device);
        $this->app['auth']->forgetGuards();

        // Buzilgan imzo.
        [$id, $options] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => $device->get($options, ['tamper_signature' => true])])
            ->assertUnprocessable();

        // userHandle boshqa foydalanuvchiga almashtirilgan.
        [$id, $options] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => $device->get($options, ['user_handle' => $other->uuid])])
            ->assertUnprocessable();

        // To'g'ri kirish counter'ni 10 ga olib chiqadi, keyin eski counter (klonlangan kalit) rad etiladi.
        [$id, $options] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => $device->get($options, ['sign_count' => 10])])->assertOk();
        $this->app['auth']->forgetGuards();
        [$id, $options] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => $device->get($options, ['sign_count' => 5])])
            ->assertUnprocessable();
    }

    public function test_unknown_credential_and_garbage_are_rejected(): void
    {
        [$id, $options] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => $this->authenticator()->get($options, ['user_handle' => 'hech-kim'])])
            ->assertUnprocessable()->assertJsonValidationErrors('credential');

        [$id] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => ['id' => 'x', 'type' => 'public-key']])
            ->assertUnprocessable();
    }

    public function test_suspended_user_cannot_sign_in_with_passkey(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticator();
        $this->register($user, $device);
        $user->forceFill(['status' => 'suspended'])->save();
        $this->app['auth']->forgetGuards();

        [$id, $options] = $this->loginStart();
        $this->postJson('/api/v1/auth/passkey/login', ['challenge_id' => $id, 'credential' => $device->get($options)])->assertForbidden();
    }

    public function test_only_owner_can_rename_or_delete(): void
    {
        $owner = User::factory()->create();
        $id = $this->register($owner, $this->authenticator());
        $this->register($owner, $this->authenticator(), 'YubiKey');

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->getJson('/api/v1/passkeys')->assertJsonCount(0, 'data');
        $this->patchJson("/api/v1/passkeys/{$id}", ['name' => 'Meniki'])->assertNotFound();
        $this->deleteJson("/api/v1/passkeys/{$id}")->assertNotFound();

        $this->actingAs($owner)->patchJson("/api/v1/passkeys/{$id}", ['name' => 'Ish noutbuki'])->assertOk()->assertJsonPath('data.name', 'Ish noutbuki');
        $this->deleteJson("/api/v1/passkeys/{$id}")->assertOk();
        $this->getJson('/api/v1/passkeys')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'YubiKey');
    }

    public function test_same_authenticator_cannot_be_registered_twice(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticator();
        $this->register($user, $device);

        $start = $this->actingAs($user)->postJson('/api/v1/passkeys/options')->json('data');
        $this->assertCount(1, $start['options']['excludeCredentials']);
        $this->postJson('/api/v1/passkeys', ['challenge_id' => $start['challenge_id'], 'credential' => $device->create($start['options'])])
            ->assertUnprocessable();
    }
}
