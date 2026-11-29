<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth\Concerns;

use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;

/**
 * The `credential` a browser posts after navigator.credentials.create() or
 * get(), in the JSON form of the WebAuthn spec, parsed once validation passed.
 */
trait CarriesPasskeyCredential
{
    private PublicKeyCredential $publicKeyCredential;

    /**
     * @return array<string, array<int, string>>
     */
    protected function credentialRules(): array
    {
        return [
            'credential' => ['required', 'array'],
            // The column is 255 wide; real credential ids are far shorter.
            'credential.id' => ['required', 'string', 'max:255'],
            'credential.rawId' => ['required', 'string', 'max:255'],
            'credential.type' => ['required', 'string', 'in:public-key'],
            'credential.response' => ['required', 'array'],
        ];
    }

    protected function passedValidation(): void
    {
        try {
            $this->publicKeyCredential = WebAuthn::fromJson(
                json_encode($this->input('credential'), JSON_THROW_ON_ERROR),
                PublicKeyCredential::class,
            );
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => __('auth.passkey_failed')]);
        }
    }

    public function credential(): PublicKeyCredential
    {
        return $this->publicKeyCredential;
    }
}
