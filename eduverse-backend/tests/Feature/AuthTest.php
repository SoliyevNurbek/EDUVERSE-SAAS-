<?php

namespace Tests\Feature;

use App\Models\User;

class AuthTest extends EduverseTestCase
{
    public function test_otp_login_creates_user_and_returns_token(): void
    {
        config(['eduverse.otp.expose_code' => true]);

        $send = $this->postJson('/api/v1/auth/otp/send', ['phone' => '90 123 45 67'])
            ->assertOk()
            ->assertJsonPath('data.phone', '+998901234567');

        $verify = $this->postJson('/api/v1/auth/otp/verify', [
            'challenge_id' => $send->json('data.challenge_id'),
            'code' => $send->json('data.debug_code'),
            'name' => 'Ali Valiyev',
        ])->assertOk()->assertJsonPath('data.is_new', true);

        $this->withToken($verify->json('data.token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Ali Valiyev')
            ->assertJsonPath('data.phone', '+998901234567');
    }

    public function test_wrong_code_is_rejected_and_code_is_single_use(): void
    {
        config(['eduverse.otp.expose_code' => true]);

        $send = $this->postJson('/api/v1/auth/otp/send', ['phone' => '+998901112233']);
        $challenge = $send->json('data.challenge_id');
        $code = $send->json('data.debug_code');
        $wrong = $code === '111111' ? '222222' : '111111';

        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => $code])->assertUnprocessable();
    }

    public function test_code_is_hidden_when_expose_is_disabled(): void
    {
        config(['eduverse.otp.expose_code' => false]);

        $this->postJson('/api/v1/auth/otp/send', ['phone' => '+998901112244'])
            ->assertOk()
            ->assertJsonMissingPath('data.debug_code');
    }

    public function test_invalid_phone_gets_uzbek_validation_message(): void
    {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Telefon raqami formati noto\'g\'ri.');
    }

    public function test_protected_routes_require_login(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('message', 'Avval tizimga kiring.');
    }

    public function test_phone_normalization(): void
    {
        $this->assertSame('+998901234567', User::normalizePhone('+998 (90) 123-45-67'));
        $this->assertSame('+998901234567', User::normalizePhone('901234567'));
    }
}
