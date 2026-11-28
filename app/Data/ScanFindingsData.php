<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A scan and what it found, violations first. */
#[TypeScript]
final class ScanFindingsData extends Data
{
    /**
     * @param  array<int, FindingData>  $findings
     */
    public function __construct(
        public ScanData $scan,
        public string $projectId,
        public array $findings,
    ) {}
}
