<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Rules\BoundedString;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `clients.update` takes: the version the form read, and the new values. */
#[TypeScript]
final class UpdateClientArgs extends Data
{
    public function __construct(
        public string $id,
        public int $version,
        #[Rule(new BoundedString(1, 128))]
        public string $name,
        public ClientRights $rights,
    ) {}
}
