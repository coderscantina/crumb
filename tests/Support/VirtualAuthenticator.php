<?php

declare(strict_types=1);

namespace Tests\Support;

use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * A software authenticator holding one ES256 passkey, so the ceremonies run
 * through the real WebAuthn library instead of recorded responses. It answers
 * the options the server hands out with the JSON a browser would post.
 * https://www.w3.org/TR/webauthn-3/#sctn-authenticator-data
 */
final class VirtualAuthenticator
{
    private const int FLAG_USER_PRESENT = 0x01;

    private const int FLAG_USER_VERIFIED = 0x04;

    private const int FLAG_BACKUP_ELIGIBLE = 0x08;

    private const int FLAG_BACKED_UP = 0x10;

    private const int FLAG_ATTESTED_DATA = 0x40;

    public readonly string $credentialId;

    private OpenSSLAsymmetricKey $key;

    private string $userHandle = '';

    private int $counter = 0;

    public function __construct()
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if ($key === false) {
            throw new RuntimeException('Could not create a P-256 key.');
        }

        $this->key = $key;
        $this->credentialId = random_bytes(32);
    }

    /**
     * The body of POST /auth/passkeys for the creation options given.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function register(array $options, ?string $origin = null, ?string $rpId = null): array
    {
        /** @var array{id: string} $rp */
        $rp = $options['rp'];
        /** @var array{id: string} $user */
        $user = $options['user'];
        $this->userHandle = $user['id'];

        $clientData = $this->clientData('webauthn.create', (string) $options['challenge'], $origin);
        $authData = $this->authenticatorData($rpId ?? $rp['id'], self::FLAG_USER_PRESENT | self::FLAG_USER_VERIFIED | self::FLAG_BACKUP_ELIGIBLE | self::FLAG_BACKED_UP | self::FLAG_ATTESTED_DATA)
            .str_repeat("\0", 16)
            .pack('n', strlen($this->credentialId))
            .$this->credentialId
            .$this->coseKey();

        $attestation = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authData));

        return $this->credential([
            'clientDataJSON' => self::b64($clientData),
            'attestationObject' => self::b64((string) $attestation),
            'transports' => ['internal'],
        ]);
    }

    /**
     * The `credential` of POST /auth/passkeys/login for the request options
     * given. Each call bumps the sign count, as a real authenticator does.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function assert(array $options, bool $userVerified = true): array
    {
        $clientData = $this->clientData('webauthn.get', (string) $options['challenge'], null);
        $flags = self::FLAG_USER_PRESENT | self::FLAG_BACKUP_ELIGIBLE | self::FLAG_BACKED_UP | ($userVerified ? self::FLAG_USER_VERIFIED : 0);
        $authData = $this->authenticatorData((string) $options['rpId'], $flags);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->credential([
            'clientDataJSON' => self::b64($clientData),
            'authenticatorData' => self::b64($authData),
            'signature' => self::b64((string) $signature),
            'userHandle' => $this->userHandle,
        ]);
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function credential(array $response): array
    {
        return [
            'id' => self::b64($this->credentialId),
            'rawId' => self::b64($this->credentialId),
            'type' => 'public-key',
            'response' => $response,
            'clientExtensionResults' => [],
            'authenticatorAttachment' => 'platform',
        ];
    }

    private function clientData(string $type, string $challenge, ?string $origin): string
    {
        return json_encode([
            'type' => $type,
            'challenge' => $challenge,
            'origin' => $origin ?? rtrim((string) config('app.url'), '/'),
            'crossOrigin' => false,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function authenticatorData(string $rpId, int $flags): string
    {
        return hash('sha256', $rpId, true).chr($flags).pack('N', ++$this->counter);
    }

    /** The public key as a COSE_Key map: EC2, ES256, P-256, x, y. */
    private function coseKey(): string
    {
        $details = openssl_pkey_get_details($this->key);

        if ($details === false) {
            throw new RuntimeException('Could not read the P-256 key.');
        }

        /** @var array{x: string, y: string} $ec */
        $ec = $details['ec'];

        return (string) MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)));
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
