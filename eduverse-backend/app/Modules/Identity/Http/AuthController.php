<?php

namespace App\Modules\Identity\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Shared\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function sendOtp(Request $request, OtpService $otp): JsonResponse
    {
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
                // Faqat lokal muhitda (SMS_DRIVER=log): kodni ekranda ko'rsatish uchun.
                'debug_code' => config('eduverse.otp.expose_code') ? $code : null,
            ]),
            'message' => 'Tasdiqlash kodi yuborildi.',
        ]);
    }

    public function verifyOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'digits:6'],
            'name' => ['nullable', 'string', 'min:2', 'max:120'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $phone = $otp->verify($data['challenge_id'], $data['code']);

        if (! $phone) {
            throw ValidationException::withMessages([
                'code' => 'Kod noto\'g\'ri yoki muddati tugagan.',
            ]);
        }

        $user = User::firstOrNew(['phone' => $phone]);
        $isNew = ! $user->exists;

        if ($isNew) {
            $user->name = $data['name'] ?? 'Foydalanuvchi';
        }

        abort_if($user->status === 'suspended', 403, 'Hisobingiz bloklangan. Administratorga murojaat qiling.');

        $user->phone_verified_at ??= now();
        $user->save();

        $token = $user->createToken($data['device_name'] ?? 'web')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'is_new' => $isNew,
                'user' => $this->profile($user),
            ],
            'message' => 'Tizimga muvaffaqiyatli kirdingiz.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profile($request->user())]);
    }

    public function updateMe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $user = $request->user();
        $user->update($data);

        return response()->json(['data' => $this->profile($user), 'message' => 'Profil saqlandi.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Tizimdan chiqdingiz.']);
    }

    private function profile(User $user): array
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
            'is_platform_admin' => $user->is_platform_admin,
            'memberships' => $memberships,
            'telegram' => $user->telegramAccount
                ? ['linked' => true, 'username' => $user->telegramAccount->username]
                : ['linked' => false, 'username' => null],
        ];
    }
}
