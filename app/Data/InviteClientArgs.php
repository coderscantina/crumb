<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Attributes\Validation\Unique;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `clients.invite` takes: whom to invite as one of the client's people. */
#[TypeScript]
final class InviteClientArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $clientId,
        #[Email(Email::RfcValidation), Max(255), Unique('users', 'email')]
        public string $email,
    ) {}
}
