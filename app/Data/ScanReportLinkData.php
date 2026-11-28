<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A signed link to one scan's report that opens without signing in until it expires. */
#[TypeScript]
final class ScanReportLinkData extends Data
{
    public function __construct(
        public string $url,
        public string $expiresAt,
    ) {}
}
