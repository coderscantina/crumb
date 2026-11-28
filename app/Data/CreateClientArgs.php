<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Rules\BoundedString;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `clients.create` takes. */
#[TypeScript]
final class CreateClientArgs extends Data
{
    public function __construct(
        #[Rule(new BoundedString(1, 128))]
        public string $name,
        public ClientRights $rights = ClientRights::ReadOnly,
    ) {}
}
