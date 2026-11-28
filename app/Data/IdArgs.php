<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One row by id: the project a query reads, the row a mutation deletes. */
#[TypeScript]
final class IdArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
    ) {}
}
