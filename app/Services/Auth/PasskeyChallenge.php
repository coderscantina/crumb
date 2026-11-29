<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Contracts\Session\Session;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use Webauthn\PublicKeyCredentialOptions;

/**
 * Keeps the options of a pending passkey ceremony in the session: one per
 * ceremony, replaced by the next one, gone after one use or the configured
 * timeout. The session is the only store shared-host mode is sure to have.
 */
class PasskeyChallenge
{
    public const string LOGIN = 'login';

    public const string REGISTER = 'register';

    private const string KEY = 'auth.passkey.';

    /**
     * Remembers the options and returns them as the browser wants them.
     *
     * @return array<array-key, mixed>
     */
    public function issue(Session $session, string $ceremony, PublicKeyCredentialOptions $options): array
    {
        $session->put(self::KEY.$ceremony, [
            'options' => WebAuthn::toJson($options),
            'expires_at' => now()->getTimestamp() + intdiv(Passkeys::timeout(), 1000),
        ]);

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * The pending options, removed in the same step, or null when there are
     * none or they expired.
     *
     * @template T of PublicKeyCredentialOptions
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public function take(Session $session, string $ceremony, string $class): ?PublicKeyCredentialOptions
    {
        $pending = $session->pull(self::KEY.$ceremony);

        if (! is_array($pending) || ! is_string($pending['options'] ?? null) || ! is_int($pending['expires_at'] ?? null)) {
            return null;
        }

        if ($pending['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        return WebAuthn::fromJson($pending['options'], $class);
    }
}
