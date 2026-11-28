<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `$defs/ThemeColors`: the banner's colours for visitors in dark mode. A
 * colour left null keeps the light one, or the dark default.
 */
#[TypeScript]
final class ThemeColorsData extends Data
{
    public function __construct(
        #[Regex(ThemeTokensData::COLOR)]
        public ?string $background = null,
        #[Regex(ThemeTokensData::COLOR)]
        public ?string $text = null,
        #[Regex(ThemeTokensData::COLOR)]
        public ?string $primary = null,
        #[Regex(ThemeTokensData::COLOR)]
        public ?string $secondary = null,
        #[Regex(ThemeTokensData::COLOR)]
        public ?string $border = null,
    ) {}
}
