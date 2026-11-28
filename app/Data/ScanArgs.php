<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The scan an operation reads or acts on: its findings, suggestions or explanation. */
#[TypeScript]
final class ScanArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $scanId,
    ) {}
}
