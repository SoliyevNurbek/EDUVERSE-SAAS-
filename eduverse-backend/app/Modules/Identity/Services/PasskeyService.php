<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\Passkey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * WebAuthn (passkey) marosimlari: ro'yxatdan o'tkazish va kirish.
 *
 * API stateless (Bearer token), shuning uchun challenge sessiyada emas, cache'da saqlanadi:
 * `challenge_id` (UUID) → options JSON, 5 daqiqa, bir marta ishlatiladi (`Cache::pull`).
 * Kirishda username so'ralmaydi (discoverable credential): kalit `userHandle` orqali foydalanuvchini aytadi.
 * Imzo, challenge, origin, rpId xeshi, foydalanuvchi tekshiruvi (UV) va sign counter kutubxonada tekshiriladi.
 */
class PasskeyService
{
    private const PURPOSE_REGISTER = 'register';

    private const PURPOSE_LOGIN = 'login';

    private ?SerializerInterface $serializer = null;

    /** @return array{challenge_id: string, options: array} */
    public function registrationOptions(User $user): array
    {
        $exclude = $user->passkeys()->get()->map(fn (Passkey $p) => PublicKeyCredentialDescriptor::create(
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            Base64UrlSafe::decodeNoPadding($p->credential_id),
            $p->transports ?? [],
        ))->all();

        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create((string) config('app.name'), $this->rpId()),
            // Foydalanuvchi ID — UUID (shaxsiy ma'lumot emas); nom — email (qurilma kalitlar ro'yxatida ko'rinadi).
            PublicKeyCredentialUserEntity::create($user->email ?? $user->uuid, $user->uuid, $user->name ?: ($user->email ?? 'EDUVERSE')),
            random_bytes(32),
            [
                PublicKeyCredentialParameters::create('public-key', -7),   // ES256
                PublicKeyCredentialParameters::create('public-key', -257), // RS256
            ],
            AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $exclude,
            $this->timeoutMs(),
        );

        return $this->remember(self::PURPOSE_REGISTER, $options, $user->id);
    }

    public function register(User $user, string $challengeId, array $credential, ?string $name): Passkey
    {
        $options = $this->recall(self::PURPOSE_REGISTER, $challengeId, PublicKeyCredentialCreationOptions::class, $user->id);
        $publicKeyCredential = $this->parseCredential($credential);

        if (! $publicKeyCredential->response instanceof AuthenticatorAttestationResponse) {
            $this->fail();
        }

        try {
            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies()->creationCeremony())
                ->check($publicKeyCredential->response, $options, $this->rpId());
        } catch (Throwable $e) {
            $this->fail($e);
        }

        $credentialId = Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId);

        if (Passkey::where('credential_id', $credentialId)->exists()) {
            throw ValidationException::withMessages(['credential' => 'Bu passkey allaqachon ro\'yxatdan o\'tgan.']);
        }

        $passkey = new Passkey(['name' => $this->cleanName($name, $credential)]);
        $passkey->forceFill([
            'user_id' => $user->id,
            'credential_id' => $credentialId,
            'record' => $this->encodeRecord($record),
            'transports' => array_values($publicKeyCredential->response->transports),
            'backed_up' => (bool) $record->backupStatus,
        ])->save();

        return $passkey;
    }

    /** @return array{challenge_id: string, options: array} */
    public function loginOptions(): array
    {
        $options = PublicKeyCredentialRequestOptions::create(
            random_bytes(32),
            $this->rpId(),
            [], // bo'sh — brauzer shu sayt uchun saqlangan passkeylarni o'zi taklif qiladi
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            $this->timeoutMs(),
        );

        return $this->remember(self::PURPOSE_LOGIN, $options, null);
    }

    public function login(string $challengeId, array $credential): User
    {
        $options = $this->recall(self::PURPOSE_LOGIN, $challengeId, PublicKeyCredentialRequestOptions::class, null);
        $publicKeyCredential = $this->parseCredential($credential);
        $response = $publicKeyCredential->response;

        if (! $response instanceof AuthenticatorAssertionResponse) {
            $this->fail();
        }

        return DB::transaction(function () use ($publicKeyCredential, $response, $options) {
            $passkey = Passkey::where('credential_id', Base64UrlSafe::encodeUnpadded($publicKeyCredential->rawId))
                ->lockForUpdate()
                ->first();

            if (! $passkey) {
                $this->fail();
            }

            try {
                // userHandle kalitning egasi bilan solishtiriladi (CheckUserHandle).
                $record = AuthenticatorAssertionResponseValidator::create($this->ceremonies()->requestCeremony())
                    ->check($this->decodeRecord($passkey->record), $response, $options, $this->rpId(), $response->userHandle);
            } catch (Throwable $e) {
                $this->fail($e);
            }

            $passkey->forceFill([
                'record' => $this->encodeRecord($record), // yangi sign counter — klonlangan kalitni aniqlash uchun
                'backed_up' => (bool) $record->backupStatus,
                'last_used_at' => now(),
            ])->save();

            return $passkey->user()->firstOrFail();
        });
    }

    public function rpId(): string
    {
        return (string) (config('eduverse.passkeys.rp_id') ?: parse_url((string) config('eduverse.frontend_url'), PHP_URL_HOST));
    }

    /** @return list<string> Ruxsat etilgan originlar: FRONTEND_URL + PASSKEY_ORIGINS */
    public function allowedOrigins(): array
    {
        $origins = [(string) config('eduverse.frontend_url'), ...(array) config('eduverse.passkeys.extra_origins', [])];

        return array_values(array_unique(array_filter(array_map(function (string $url) {
            $parts = parse_url(trim($url));

            if (! isset($parts['scheme'], $parts['host'])) {
                return null;
            }

            return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        }, $origins))));
    }

    private function ceremonies(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins($this->allowedOrigins());

        return $factory;
    }

    private function serializer(): SerializerInterface
    {
        return $this->serializer ??= (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))->create();
    }

    private function remember(string $purpose, PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options, ?int $userId): array
    {
        $json = $this->serializer()->serialize($options, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);
        $challengeId = (string) Str::uuid();

        Cache::put($this->cacheKey($challengeId), [
            'purpose' => $purpose,
            'user_id' => $userId,
            'options' => $json,
        ], now()->addSeconds((int) config('eduverse.passkeys.challenge_ttl', 300)));

        return ['challenge_id' => $challengeId, 'options' => json_decode($json, true, flags: JSON_THROW_ON_ERROR)];
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function recall(string $purpose, string $challengeId, string $class, ?int $userId): object
    {
        $stored = Str::isUuid($challengeId) ? Cache::pull($this->cacheKey($challengeId)) : null;

        if (! is_array($stored) || $stored['purpose'] !== $purpose || $stored['user_id'] !== $userId) {
            throw ValidationException::withMessages(['challenge_id' => 'So\'rov muddati tugagan. Qaytadan urinib ko\'ring.']);
        }

        return $this->serializer()->deserialize($stored['options'], $class, 'json');
    }

    private function parseCredential(array $credential): PublicKeyCredential
    {
        try {
            $parsed = $this->serializer()->deserialize(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
        } catch (Throwable $e) {
            $this->fail($e);
        }

        return $parsed;
    }

    private function encodeRecord(CredentialRecord $record): string
    {
        return $this->serializer()->serialize($record, 'json');
    }

    private function decodeRecord(string $json): CredentialRecord
    {
        return $this->serializer()->deserialize($json, CredentialRecord::class, 'json');
    }

    private function cleanName(?string $name, array $credential): string
    {
        $name = trim(strip_tags((string) $name));

        if ($name !== '') {
            return mb_substr($name, 0, 80);
        }

        return ($credential['authenticatorAttachment'] ?? null) === 'cross-platform' ? 'Xavfsizlik kaliti' : 'Passkey';
    }

    private function timeoutMs(): int
    {
        return (int) config('eduverse.passkeys.timeout_seconds', 120) * 1000;
    }

    private function cacheKey(string $challengeId): string
    {
        return 'webauthn:'.$challengeId;
    }

    /** Sababni foydalanuvchiga aytmaymiz (hujumchiga yordam bermaslik uchun), logga yozamiz. */
    private function fail(?Throwable $e = null): never
    {
        if ($e) {
            Log::info('Passkey tekshiruvi rad etildi', ['error' => $e->getMessage()]);
        }

        throw ValidationException::withMessages(['credential' => 'Passkeyni tasdiqlab bo\'lmadi. Qaytadan urinib ko\'ring.']);
    }
}
