<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Theme;
use Spatie\LaravelData\Attributes\Validation\In;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `$defs/ThemeTokens`: overrides of the banner's default look. A token left
 * null keeps the default. Patterns as in the schema; colours lowercase hex.
 * `buttons` draws Reject all and Accept all filled or outlined, `dark` holds
 * the colours for visitors in dark mode.
 */
#[TypeScript]
final class ThemeTokensData extends Data
{
    public function __construct(
        #[Regex(self::COLOR)]
        public ?string $background = null,
        #[Regex(self::COLOR)]
        public ?string $text = null,
        #[Regex(self::COLOR)]
        public ?string $primary = null,
        #[Regex(self::COLOR)]
        public ?string $secondary = null,
        #[Regex(self::COLOR)]
        public ?string $border = null,
        #[Max(200), Regex('/^[A-Za-z0-9 ,\'"-]*$/')]
        public ?string $font = null,
        #[Regex(self::LENGTH)]
        public ?string $radius = null,
        #[Regex(self::LENGTH)]
        public ?string $spacing = null,
        #[Max(200), Regex('/^(?!.*url\()[a-z0-9 ,.#()%-]*$/')]
        public ?string $shadow = null,
        #[In(['filled', 'outline']), LiteralTypeScriptType("'filled' | 'outline' | null")]
        public ?string $buttons = null,
        public ?ThemeColorsData $dark = null,
    ) {}

    public const string COLOR = '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/';

    public const string LENGTH = '/^(0|\d+(\.\d+)?(px|rem|em))$/';

    /**
     * @return array<string, string|array<string, string>> the tokens that are set
     */
    public function set(): array
    {
        return Theme::tokens(['tokens' => $this->toArray()]);
    }
}
