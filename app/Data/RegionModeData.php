<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ConsentMode;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One region override of a project's policy: `US-CA` uses `opt-out`. */
#[TypeScript]
final class RegionModeData extends Data
{
    public function __construct(
        // `$defs/Region`: a country, EEA, or a US state.
        #[Regex('/^([A-Z]{2}|EEA|US-[A-Z]{2})$/')]
        public string $region,
        public ConsentMode $mode,
    ) {}
}
