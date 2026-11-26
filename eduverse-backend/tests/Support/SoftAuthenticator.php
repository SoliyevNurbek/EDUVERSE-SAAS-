<?php

namespace Tests\Support;

use OpenSSLAsymmetricKey;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * Testlar uchun dasturiy WebAuthn authenticator: haqiqiy ES256 (P-256) kalit, CBOR, authenticatorData va imzo.
 * Brauzer `navigator.credentials.create/get` qaytaradigan JSON'ni (PublicKeyCredential.toJSON) yasaydi.
 */
class SoftAuthenticator
{
    public string $credentialId;

    public string $origin;

    public int $signCount = 0;

    private OpenSSLAsymmetricKey $key;

    private ?string $userHandle = null;

    public function __construct(string $origin, private string $rpId)
    {
        $this->origin = $origin;
        $this->credentialId = random_bytes(32);
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        // Windows PHP'da openssl.cnf standart joyda bo'lmaydi.
        $bundled = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (! getenv('OPENSSL_CONF') && is_file($bundled)) {
            $options['config'] = $bundled;
        }
        $key = openssl_pkey_new($options);
        assert($key instanceof OpenSSLAsymmetricKey, 'EC kalit yaratilmadi: '.openssl_error_string());
        $this->key = $key;
    }

    /** @param array $options serverdan kelgan PublicKeyCredentialCreationOptions (JSON) */
    public function create(array $options, array $overrides = []): array
    {
        $this->userHandle = Base64UrlSafe::decodeNoPadding($options['user']['id']);
        $clientData = $this->clientData('webauthn.create', $options['challenge']);

        $ec = openssl_pkey_get_details($this->key)['ec'];
        $coseKey = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => self::bytes(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)), -3 => self::bytes(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))]);

        $authData = hash('sha256', $overrides['rp_id'] ?? $this->rpId, true)
            .chr(0x01 | 0x04 | 0x40) // UP | UV | AT
            .pack('N', $this->signCount)
            .str_repeat("\0", 16) // AAGUID
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$coseKey;

        $attestation = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => self::bytes($authData)]);
        $id = Base64UrlSafe::encodeUnpadded($this->credentialId);

        return [
            'id' => $id,
            'rawId' => $id,
            'type' => 'public-key',
            'authenticatorAttachment' => 'platform',
            'clientExtensionResults' => new \stdClass,
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
                'attestationObject' => Base64UrlSafe::encodeUnpadded($attestation),
                'transports' => ['internal', 'hybrid'],
            ],
        ];
    }

    /** @param array $options serverdan kelgan PublicKeyCredentialRequestOptions (JSON) */
    public function get(array $options, array $overrides = []): array
    {
        $this->signCount = $overrides['sign_count'] ?? $this->signCount + 1;
        $clientData = $this->clientData('webauthn.get', $options['challenge']);
        $authData = hash('sha256', $this->rpId, true).chr(0x01 | 0x04).pack('N', $this->signCount);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        if ($overrides['tamper_signature'] ?? false) {
            $signature[strlen($signature) - 1] = chr(ord($signature[strlen($signature) - 1]) ^ 0x01);
        }

        $id = Base64UrlSafe::encodeUnpadded($this->credentialId);

        return [
            'id' => $id,
            'rawId' => $id,
            'type' => 'public-key',
            'authenticatorAttachment' => 'platform',
            'clientExtensionResults' => new \stdClass,
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
                'authenticatorData' => Base64UrlSafe::encodeUnpadded($authData),
                'signature' => Base64UrlSafe::encodeUnpadded($signature),
                'userHandle' => Base64UrlSafe::encodeUnpadded($overrides['user_handle'] ?? $this->userHandle),
            ],
        ];
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    }

    /** Bayt qatorini matndan ajratish uchun belgi (CBOR major type 2). */
    private static function bytes(string $value): object
    {
        return (object) ['bytes' => $value];
    }

    /** Minimal CBOR kodlovchi: butun son, bayt, matn, map (faqat shu test uchun). */
    private static function cbor(mixed $value): string
    {
        return match (true) {
            is_int($value) => $value >= 0 ? self::head(0, $value) : self::head(1, -1 - $value),
            is_object($value) => self::head(2, strlen($value->bytes)).$value->bytes,
            is_string($value) => self::head(3, strlen($value)).$value,
            is_array($value) => self::head(5, count($value)).implode('', array_map(
                fn ($k, $v) => self::cbor($k).self::cbor($v), array_keys($value), $value)),
        };
    }

    private static function head(int $major, int $length): string
    {
        $m = $major << 5;

        return match (true) {
            $length < 24 => chr($m | $length),
            $length < 0x100 => chr($m | 24).chr($length),
            $length < 0x10000 => chr($m | 25).pack('n', $length),
            default => chr($m | 26).pack('N', $length),
        };
    }
}
