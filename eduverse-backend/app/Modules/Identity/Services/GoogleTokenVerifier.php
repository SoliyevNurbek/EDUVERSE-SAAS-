<?php

namespace App\Modules\Identity\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google Identity Services bergan ID tokenni (JWT) Google'ning rasmiy tokeninfo
 * endpointi orqali tekshiradi. Tekshiriladi: imzo (Google tomonida), aud = bizning Client ID,
 * iss = accounts.google.com, muddati, email tasdiqlangani.
 */
class GoogleTokenVerifier
{
    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'));
    }

    /** @return array{sub: string, email: string, name: ?string, picture: ?string}|null */
    public function verify(string $idToken): ?array
    {
        if (! $this->isConfigured() || strlen($idToken) > 4096) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $claims = $response->json();
        $validIssuer = in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true);
        $validAudience = hash_equals((string) config('services.google.client_id'), (string) ($claims['aud'] ?? ''));
        $notExpired = (int) ($claims['exp'] ?? 0) > time();
        $emailVerified = in_array($claims['email_verified'] ?? null, [true, 'true'], true);

        if (! $validIssuer || ! $validAudience || ! $notExpired || ! $emailVerified || empty($claims['sub']) || empty($claims['email'])) {
            return null;
        }

        return [
            'sub' => (string) $claims['sub'],
            'email' => mb_strtolower((string) $claims['email']),
            'name' => $claims['name'] ?? null,
            'picture' => $claims['picture'] ?? null,
        ];
    }
}
