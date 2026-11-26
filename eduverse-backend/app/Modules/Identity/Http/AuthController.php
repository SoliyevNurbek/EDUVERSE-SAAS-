<?php

namespace App\Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\EmailVerification;
use App\Modules\Identity\Services\EmailCodeService;
use App\Modules\Identity\Services\GoogleTokenVerifier;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Shared\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Kirish usullari: email + parol (email kod bilan tasdiqlanadi) va Google.
 * Telefon/SMS orqali kirish AUTH_PHONE_OTP=true bo'lgandagina ishlaydi.
 */
class AuthController extends Controller
{
    /** Frontend qaysi tugmalarni ko'rsatishini shu yerdan biladi. */
    public function config(GoogleTokenVerifier $google): JsonResponse
    {
        return response()->json(['data' => [
            'email' => true,
            'google_client_id' => $google->isConfigured() ? config('services.google.client_id') : null,
            'phone_otp' => (bool) config('eduverse.auth.phone_otp_enabled'),
        ]]);
    }

    public function register(Request $request, EmailCodeService $codes): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $email = mb_strtolower(trim($data['email']));
        $user = User::where('email', $email)->first();

        if ($user && $user->email_verified_at) {
            throw ValidationException::withMessages(['email' => 'Bu email bilan hisob allaqachon bor. Kiring yoki parolni tiklang.']);
        }

        // Tasdiqlanmagan hisob qayta ro'yxatdan o'tsa — ma'lumotlari yangilanadi (email egasi kod bilan tasdiqlaydi).
        $user ??= new User(['email' => $email]);
        $user->name = $data['name'];
        $user->password = $data['password'];
        $user->save();

        return $this->challengeResponse($codes->send($email, EmailVerification::PURPOSE_VERIFY, $request->ip()), $email,
            'Emailingizga 6 xonali tasdiqlash kodi yuborildi.');
    }

    public function verifyEmail(Request $request, EmailCodeService $codes): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
        ]);

        $email = $codes->verify($data['challenge_id'], $data['code'], EmailVerification::PURPOSE_VERIFY);

        if (! $email) {
            throw ValidationException::withMessages(['code' => 'Kod noto\'g\'ri yoki muddati tugagan.']);
        }

        $user = User::where('email', $email)->firstOrFail();
        $user->email_verified_at ??= now();
        $user->save();

        return $this->issueToken($user, $request, 'Email tasdiqlandi. Xush kelibsiz!');
    }

    public function resendCode(Request $request, EmailCodeService $codes): JsonResponse
    {
        $email = mb_strtolower(trim($request->validate(['email' => ['required', 'email:rfc', 'max:190']])['email']));
        $user = User::where('email', $email)->whereNull('email_verified_at')->first();

        // Hisob borligini oshkor qilmaslik uchun javob har doim bir xil ko'rinishda.
        $sent = $user ? $codes->send($email, EmailVerification::PURPOSE_VERIFY, $request->ip()) : null;

        return $this->challengeResponse($sent, $email, 'Agar hisob tasdiqlanmagan bo\'lsa, emailga yangi kod yuborildi.');
    }

    public function login(Request $request, EmailCodeService $codes): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $email = mb_strtolower(trim($data['email']));
        $user = User::where('email', $email)->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            $hint = $user && ! $user->password && $user->google_id ? ' Bu hisob Google orqali ochilgan — «Google bilan kirish» ni bosing.' : '';

            throw ValidationException::withMessages(['email' => 'Email yoki parol noto\'g\'ri.'.$hint]);
        }

        abort_if($user->status === 'suspended', 403, 'Hisobingiz bloklangan. Administratorga murojaat qiling.');

        if (! $user->email_verified_at) {
            return $this->challengeResponse($codes->send($email, EmailVerification::PURPOSE_VERIFY, $request->ip()), $email,
                'Avval emailingizni tasdiqlang — yangi kod yuborildi.', ['needs_verification' => true], 202);
        }

        return $this->issueToken($user, $request, 'Tizimga muvaffaqiyatli kirdingiz.');
    }

    public function forgotPassword(Request $request, EmailCodeService $codes): JsonResponse
    {
        $email = mb_strtolower(trim($request->validate(['email' => ['required', 'email:rfc', 'max:190']])['email']));
        $user = User::where('email', $email)->first();
        $sent = $user ? $codes->send($email, EmailVerification::PURPOSE_RESET, $request->ip()) : null;

        return $this->challengeResponse($sent, $email, 'Agar bu email ro\'yxatdan o\'tgan bo\'lsa, parolni tiklash kodi yuborildi.');
    }

    public function resetPassword(Request $request, EmailCodeService $codes): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $email = $codes->verify($data['challenge_id'], $data['code'], EmailVerification::PURPOSE_RESET);

        if (! $email) {
            throw ValidationException::withMessages(['code' => 'Kod noto\'g\'ri yoki muddati tugagan.']);
        }

        $user = User::where('email', $email)->firstOrFail();

        DB::transaction(function () use ($user, $data) {
            $user->password = $data['password'];
            $user->email_verified_at ??= now();
            $user->save();
            $user->tokens()->delete(); // boshqa qurilmalardagi sessiyalar yopiladi
        });

        return $this->issueToken($user, $request, 'Parol yangilandi.');
    }

    /** Google Identity Services ID tokeni bilan kirish yoki ro'yxatdan o'tish. */
    public function google(Request $request, GoogleTokenVerifier $google): JsonResponse
    {
        abort_unless($google->isConfigured(), 404, 'Google orqali kirish sozlanmagan.');

        $credential = $request->validate(['credential' => ['required', 'string', 'max:4096']])['credential'];
        $profile = $google->verify($credential);

        if (! $profile) {
            throw ValidationException::withMessages(['credential' => 'Google tasdiqlashi muvaffaqiyatsiz. Qayta urinib ko\'ring.']);
        }

        $user = DB::transaction(function () use ($profile) {
            $user = User::where('google_id', $profile['sub'])->lockForUpdate()->first()
                ?? User::where('email', $profile['email'])->lockForUpdate()->first()
                ?? new User(['email' => $profile['email'], 'name' => $profile['name'] ?: 'Foydalanuvchi']);

            // Tasdiqlanmagan hisobning paroli va ismini email egasi emas, boshqa odam qo'ygan bo'lishi
            // mumkin (oldindan egallab olish hujumi). Google emailni tasdiqlagani uchun ular bekor qilinadi.
            if ($user->exists && ! $user->email_verified_at) {
                $user->password = null;
                $user->name = $profile['name'] ?: $user->name;
                $user->tokens()->delete();
            }

            // Google emailni tasdiqlagan — mavjud email hisobiga Google bog'lanadi.
            $user->google_id ??= $profile['sub'];
            $user->avatar_url = $profile['picture'] ?? $user->avatar_url;
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        });

        abort_if($user->status === 'suspended', 403, 'Hisobingiz bloklangan. Administratorga murojaat qiling.');

        return $this->issueToken($user, $request, 'Google orqali kirdingiz.', ['is_new' => $user->wasRecentlyCreated]);
    }

    public function sendOtp(Request $request, OtpService $otp): JsonResponse
    {
        abort_unless(config('eduverse.auth.phone_otp_enabled'), 404);

        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+?998[\s\-()]*(\d[\s\-()]*){9}$|^(\d[\s\-()]*){9}$/'],
        ]);

        $phone = User::normalizePhone($data['phone']);
        ['verification' => $verification, 'code' => $code] = $otp->send($phone, $request->ip());

        return response()->json([
            'data' => array_filter([
                'challenge_id' => $verification->uuid,
                'phone' => $phone,
                'expires_at' => $verification->expires_at->toIso8601String(),
                'debug_code' => config('eduverse.auth.expose_codes') ? $code : null,
            ]),
            'message' => 'Tasdiqlash kodi yuborildi.',
        ]);
    }

    public function verifyOtp(Request $request, OtpService $otp): JsonResponse
    {
        abort_unless(config('eduverse.auth.phone_otp_enabled'), 404);

        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
        ]);

        $phone = $otp->verify($data['challenge_id'], $data['code']);

        if (! $phone) {
            throw ValidationException::withMessages(['code' => 'Kod noto\'g\'ri yoki muddati tugagan.']);
        }

        $user = User::firstOrNew(['phone' => $phone]);
        $user->name ??= $data['name'] ?? 'Foydalanuvchi';
        $user->phone_verified_at ??= now();
        $user->save();

        abort_if($user->status === 'suspended', 403, 'Hisobingiz bloklangan. Administratorga murojaat qiling.');

        return $this->issueToken($user, $request, 'Tizimga muvaffaqiyatli kirdingiz.');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => self::profile($request->user())]);
    }

    public function updateMe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+?998[\s\-()]*(\d[\s\-()]*){9}$/'],
        ]);

        $user = $request->user();

        if (array_key_exists('phone', $data)) {
            $data['phone'] = $data['phone'] ? User::normalizePhone($data['phone']) : null;

            if ($data['phone'] && User::where('phone', $data['phone'])->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['phone' => 'Bu raqam boshqa hisobga biriktirilgan.']);
            }
        }

        $user->update($data);

        return response()->json(['data' => self::profile($user), 'message' => 'Profil saqlandi.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Tizimdan chiqdingiz.']);
    }

    private function issueToken(User $user, Request $request, string $message, array $extra = []): JsonResponse
    {
        return self::tokenResponse($user, $request, $message, $extra);
    }

    /** Yangi Sanctum token va profil — barcha kirish usullari (parol, Google, passkey) uchun bir xil javob. */
    public static function tokenResponse(User $user, Request $request, string $message, array $extra = []): JsonResponse
    {
        $device = mb_substr((string) $request->userAgent(), 0, 120) ?: 'web';

        return response()->json([
            'data' => [
                'token' => $user->createToken($device)->plainTextToken,
                'user' => self::profile($user),
            ] + $extra,
            'message' => $message,
        ]);
    }

    /** @param array{verification: EmailVerification, code: string}|null $sent */
    private function challengeResponse(?array $sent, string $email, string $message, array $extra = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => array_filter([
                // Hisob topilmasa ham soxta challenge qaytariladi — mavjudlik oshkor qilinmaydi.
                'challenge_id' => $sent ? $sent['verification']->uuid : (string) Str::uuid(),
                'email' => $email,
                'debug_code' => $sent && config('eduverse.auth.expose_codes') ? $sent['code'] : null,
            ]) + $extra,
            'message' => $message,
        ], $status);
    }

    public static function profile(User $user): array
    {
        $user->loadMissing('tenants', 'telegramAccount');

        $memberships = $user->tenants
            ->groupBy('id')
            ->map(fn ($rows) => [
                'tenant' => Present::tenant($rows->first()),
                'roles' => $rows->pluck('pivot.role')->unique()->values()->all(),
            ])
            ->values()
            ->all();

        return Present::user($user, true) + [
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'has_password' => $user->password !== null,
            'google_linked' => $user->google_id !== null,
            'passkeys_count' => $user->passkeys()->count(),
            'is_platform_admin' => $user->is_platform_admin,
            'memberships' => $memberships,
            'telegram' => $user->telegramAccount
                ? ['linked' => true, 'username' => $user->telegramAccount->username]
                : ['linked' => false, 'username' => null],
        ];
    }
}
