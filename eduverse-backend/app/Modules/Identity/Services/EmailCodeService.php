<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Mail\EmailCodeMail;
use App\Modules\Identity\Models\EmailVerification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Emailga 6 xonali bir martalik kod yuboradi (ro'yxatdan o'tishni tasdiqlash va parolni tiklash).
 * Kod bazada faqat hash ko'rinishida saqlanadi; urinishlar soni cheklangan.
 */
class EmailCodeService
{
    /** @return array{verification: EmailVerification, code: string} */
    public function send(string $email, string $purpose, ?string $ip): array
    {
        $code = (string) random_int(100000, 999999);

        // Shu email uchun oldingi ishlatilmagan kodlar bekor qilinadi.
        EmailVerification::where('email', $email)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $verification = EmailVerification::create([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'ip_address' => $ip,
            'expires_at' => now()->addMinutes((int) config('eduverse.auth.code_ttl_minutes')),
        ]);

        Mail::to($email)->send(new EmailCodeMail($code, $purpose));

        return ['verification' => $verification, 'code' => $code];
    }

    /** Kod to'g'ri bo'lsa emailni qaytaradi (kod ishlatilgan deb belgilanadi), aks holda null. */
    public function verify(string $challengeId, string $code, string $purpose): ?string
    {
        return DB::transaction(function () use ($challengeId, $code, $purpose) {
            $v = EmailVerification::where('uuid', $challengeId)->where('purpose', $purpose)->lockForUpdate()->first();

            if (! $v || $v->consumed_at || $v->expires_at->isPast() || $v->attempts >= (int) config('eduverse.auth.max_attempts')) {
                return null;
            }

            $v->increment('attempts');

            if (! Hash::check($code, $v->code_hash)) {
                return null;
            }

            $v->forceFill(['consumed_at' => now()])->save();

            return $v->email;
        });
    }
}
