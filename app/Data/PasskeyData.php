<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Passkey;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A passkey as its owner sees it. The public key and sign count stay on the server. */
#[TypeScript]
final class PasskeyData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        /** The authenticator's make, when its AAGUID is known: "iCloud Keychain", "YubiKey 5". */
        public ?string $authenticator,
        /** Backed up to a password manager or platform account, so it survives losing the device. */
        public bool $synced,
        public ?string $lastUsedAt,
        public string $createdAt,
    ) {}

    public static function fromModel(Passkey $passkey): self
    {
        return new self(
            id: $passkey->id,
            name: $passkey->name,
            authenticator: $passkey->authenticator,
            synced: ($passkey->credential['backupStatus'] ?? false) === true,
            lastUsedAt: $passkey->last_used_at?->toIso8601String(),
            createdAt: $passkey->created_at?->toIso8601String() ?? '',
        );
    }
}
