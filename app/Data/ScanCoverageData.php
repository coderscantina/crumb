<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How many of a scan's pages one pass observed: loaded, settled and
 * recorded. A page that failed in that pass is not observed there, so it
 * says nothing about what that pass would have found on it.
 */
#[TypeScript]
final class ScanCoverageData extends Data
{
    public function __construct(
        #[LiteralTypeScriptType("'no-consent' | 'accept-all'")]
        public string $pass,
        public int $observed,
        public int $total,
    ) {}
}
