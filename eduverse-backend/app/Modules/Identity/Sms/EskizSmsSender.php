<?php

namespace App\Modules\Identity\Sms;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Eskiz.uz SMS shlyuzi (https://notify.eskiz.uz). Kalitlar .env dagi ESKIZ_* qiymatlaridan olinadi.
 */
class EskizSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $email,
        private readonly string $password,
        private readonly string $from,
    ) {}

    public function send(string $phone, string $message): void
    {
        $response = Http::withToken($this->token())
            ->asForm()
            ->timeout(15)
            ->post($this->baseUrl.'/api/message/sms/send', [
                'mobile_phone' => ltrim($phone, '+'),
                'message' => $message,
                'from' => $this->from,
            ]);

        if ($response->status() === 401) {
            Cache::forget('eskiz.token');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Eskiz SMS yuborilmadi: HTTP '.$response->status());
        }
    }

    private function token(): string
    {
        return Cache::remember('eskiz.token', now()->addDays(25), function (): string {
            $response = Http::asForm()->timeout(15)->post($this->baseUrl.'/api/auth/login', [
                'email' => $this->email,
                'password' => $this->password,
            ]);

            $token = $response->json('data.token');

            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException('Eskiz avtorizatsiyasi muvaffaqiyatsiz.');
            }

            return $token;
        });
    }
}
