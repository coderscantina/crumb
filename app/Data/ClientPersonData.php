<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One of a client's people. */
#[TypeScript]
final class ClientPersonData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
    ) {}
}
