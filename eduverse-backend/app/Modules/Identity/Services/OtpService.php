<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\PhoneVerification;
use App\Modules\Identity\Sms\SmsSender;
use Illuminate\Support\Facades\Hash;

class OtpService
{
    public function __construct(private readonly SmsSender $sms) {}

    /**
     * @return array{verification: PhoneVerification, code: string}
     */
    public function send(string $phone, ?string $ip): array
    {
        $code = (string) random_int(100000, 999999);

        $verification = PhoneVerification::create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'ip_address' => $ip,
            'expires_at' => now()->addMinutes((int) config('eduverse.otp.ttl_minutes')),
        ]);

        $this->sms->send($phone, "EDUVERSE tasdiqlash kodi: {$code}. Kodni hech kimga bermang.");

        return ['verification' => $verification, 'code' => $code];
    }

    /**
     * Kod to'g'ri bo'lsa tasdiqlangan telefon raqamini qaytaradi, aks holda null.
     */
    public function verify(string $challengeId, string $code): ?string
    {
        $verification = PhoneVerification::where('uuid', $challengeId)->first();

        if (! $verification || $verification->consumed_at || $verification->expires_at->isPast()) {
            return null;
        }

        if ($verification->attempts >= (int) config('eduverse.otp.max_attempts')) {
            return null;
        }

        $verification->increment('attempts');

        if (! Hash::check($code, $verification->code_hash)) {
            return null;
        }

        $verification->forceFill(['consumed_at' => now()])->save();

        return $verification->phone;
    }
}
