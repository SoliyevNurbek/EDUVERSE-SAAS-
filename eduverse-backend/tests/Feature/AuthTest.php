<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Mail\EmailCodeMail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class AuthTest extends EduverseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['eduverse.auth.expose_codes' => true]);
    }

    private function register(string $email = 'ali@example.com', string $password = 'Parol123')
    {
        return $this->postJson('/api/v1/auth/register', [
            'name' => 'Ali Valiyev',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    public function test_register_verify_and_login(): void
    {
        $reg = $this->register('Ali@Example.com')->assertOk()->assertJsonPath('data.email', 'ali@example.com');
        Mail::assertSent(EmailCodeMail::class, fn ($m) => $m->hasTo('ali@example.com') && $m->code === $reg->json('data.debug_code'));

        // Tasdiqlanmagan hisob bilan kirish — token berilmaydi, yangi kod yuboriladi.
        $this->postJson('/api/v1/auth/login', ['email' => 'ali@example.com', 'password' => 'Parol123'])
            ->assertStatus(202)->assertJsonPath('data.needs_verification', true)->assertJsonMissingPath('data.token');

        $challenge = $this->postJson('/api/v1/auth/email/resend', ['email' => 'ali@example.com'])->json('data');

        $token = $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $challenge['challenge_id'], 'code' => $challenge['debug_code']])
            ->assertOk()->json('data.token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.email', 'ali@example.com')
            ->assertJsonPath('data.has_password', true);

        $this->postJson('/api/v1/auth/login', ['email' => 'ALI@example.com', 'password' => 'Parol123'])
            ->assertOk()->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_wrong_password_and_weak_password(): void
    {
        User::factory()->create(['email' => 'bor@example.com']);

        $this->postJson('/api/v1/auth/login', ['email' => 'bor@example.com', 'password' => 'notogri1'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Email yoki parol noto\'g\'ri.');

        $this->register('yangi@example.com', 'qisqa')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->register('bor@example.com')->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_code_is_single_use_and_attempts_are_limited(): void
    {
        $reg = $this->register()->json('data');
        $wrong = $reg['debug_code'] === '111111' ? '222222' : '111111';

        $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $reg['challenge_id'], 'code' => $wrong])->assertUnprocessable();
        $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $reg['challenge_id'], 'code' => $reg['debug_code']])->assertOk();
        $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $reg['challenge_id'], 'code' => $reg['debug_code']])->assertUnprocessable();

        $reg = $this->register('boshqa@example.com')->json('data');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $reg['challenge_id'], 'code' => $wrong]);
        }
        // 5 ta xato urinishdan keyin to'g'ri kod ham qabul qilinmaydi.
        $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $reg['challenge_id'], 'code' => $reg['debug_code']])->assertUnprocessable();
    }

    public function test_password_reset_revokes_old_sessions(): void
    {
        $user = User::factory()->create(['email' => 'eski@example.com']);
        $old = $user->createToken('eski')->plainTextToken;

        // Mavjud bo'lmagan email uchun ham bir xil javob (hisob borligi oshkor qilinmaydi).
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'yoq@example.com'])->assertOk()->assertJsonMissingPath('data.debug_code');

        $reset = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'eski@example.com'])->assertOk()->json('data');

        $this->postJson('/api/v1/auth/password/reset', [
            'challenge_id' => $reset['challenge_id'], 'code' => $reset['debug_code'],
            'password' => 'YangiParol1', 'password_confirmation' => 'YangiParol1',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => 'eski@example.com', 'password' => 'YangiParol1'])->assertOk();
    }

    public function test_codes_hidden_when_expose_disabled(): void
    {
        config(['eduverse.auth.expose_codes' => false]);

        $this->register()->assertOk()->assertJsonMissingPath('data.debug_code');
    }

    public function test_google_login_creates_and_links_accounts(): void
    {
        config(['services.google.client_id' => 'client-123.apps.googleusercontent.com']);
        $claims = fn (array $over = []) => $over + [
            'iss' => 'https://accounts.google.com', 'aud' => 'client-123.apps.googleusercontent.com',
            'sub' => 'g-1', 'email' => 'Gulnora@Gmail.com', 'email_verified' => 'true',
            'name' => 'Gulnora', 'picture' => 'https://lh3.googleusercontent.com/a/x', 'exp' => (string) (time() + 600),
        ];

        $this->getJson('/api/v1/auth/config')->assertJsonPath('data.google_client_id', 'client-123.apps.googleusercontent.com');

        Http::fake(['oauth2.googleapis.com/*' => Http::sequence()
            ->push($claims())
            ->push($claims(['sub' => 'g-2', 'email' => 'aziz@gmail.com']))]);
        $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])
            ->assertOk()->assertJsonPath('data.is_new', true)->assertJsonPath('data.user.email', 'gulnora@gmail.com');

        // Mavjud email hisobiga Google bog'lanadi.
        $existing = User::factory()->create(['email' => 'aziz@gmail.com']);
        $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])->assertOk()->assertJsonPath('data.user.id', $existing->uuid);
        $this->assertNotNull($existing->refresh()->google_id);
    }

    public function test_google_sign_in_discards_password_set_by_unverified_registrant(): void
    {
        // Hujumchi qurbonning emaili bilan ro'yxatdan o'tadi, lekin kodni tasdiqlay olmaydi.
        $this->register('qurbon@gmail.com', 'Hujum123')->assertOk();

        config(['services.google.client_id' => 'client-123']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response([
            'iss' => 'accounts.google.com', 'aud' => 'client-123', 'sub' => 'g-9', 'email' => 'qurbon@gmail.com',
            'email_verified' => 'true', 'name' => 'Haqiqiy Egasi', 'exp' => (string) (time() + 600),
        ])]);

        $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])->assertOk()
            ->assertJsonPath('data.user.has_password', false)
            ->assertJsonPath('data.user.name', 'Haqiqiy Egasi');

        // Hujumchi qo'ygan parol endi ishlamaydi.
        $this->postJson('/api/v1/auth/login', ['email' => 'qurbon@gmail.com', 'password' => 'Hujum123'])->assertUnprocessable();
    }

    public function test_google_keeps_password_of_verified_account(): void
    {
        $user = User::factory()->create(['email' => 'egasi@gmail.com', 'password' => 'Parol123', 'email_verified_at' => now()]);

        config(['services.google.client_id' => 'client-123']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response([
            'iss' => 'accounts.google.com', 'aud' => 'client-123', 'sub' => 'g-10', 'email' => 'egasi@gmail.com',
            'email_verified' => 'true', 'exp' => (string) (time() + 600),
        ])]);

        $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])->assertOk()->assertJsonPath('data.user.has_password', true);
        $this->postJson('/api/v1/auth/login', ['email' => 'egasi@gmail.com', 'password' => 'Parol123'])->assertOk();
        $this->assertSame('g-10', $user->refresh()->google_id);
    }

    public function test_google_rejects_bad_tokens(): void
    {
        config(['services.google.client_id' => 'client-123']);
        $base = ['iss' => 'accounts.google.com', 'aud' => 'client-123', 'sub' => 'g', 'email' => 'a@b.uz', 'email_verified' => 'true', 'exp' => (string) (time() + 60)];

        $this->withoutMiddleware(ThrottleRequests::class);
        $bad = [['aud' => 'boshqa-client'], ['email_verified' => 'false'], ['exp' => (string) (time() - 1)], ['iss' => 'evil.com']];
        $sequence = Http::sequence();
        foreach ($bad as $over) {
            $sequence->push($over + $base);
        }
        Http::fake(['oauth2.googleapis.com/*' => $sequence->push(['error' => 'invalid_token'], 400)]);

        foreach ($bad as $_) {
            $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])->assertUnprocessable();
        $this->assertSame(0, User::count());

        config(['services.google.client_id' => null]);
        $this->postJson('/api/v1/auth/google', ['credential' => 'jwt'])->assertNotFound();
    }

    public function test_phone_otp_disabled_by_default(): void
    {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '+998901234567'])->assertNotFound();

        config(['eduverse.auth.phone_otp_enabled' => true]);
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '+998901234567'])->assertOk();
    }

    public function test_invited_user_can_claim_account_by_registering(): void
    {
        $invited = User::findOrInvite('taklif@example.com', 'Taklif');
        $this->assertNull($invited->password);

        $reg = $this->register('taklif@example.com')->assertOk()->json('data');
        $this->postJson('/api/v1/auth/email/verify', ['challenge_id' => $reg['challenge_id'], 'code' => $reg['debug_code']])
            ->assertOk()->assertJsonPath('data.user.id', $invited->uuid);
    }
}
