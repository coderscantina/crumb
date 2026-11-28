<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The project a query reads: its row, services, publications or preview. */
#[TypeScript]
final class ProjectArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
    ) {}
}
