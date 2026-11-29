<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The brand the shell and the mails show, resolved by App\Support\Brand:
 * the install's, or a team's on top of it. `whiteLabel` is false while
 * nothing replaces crumb's own name and mark. `accent` is the light-mode
 * value, `accentDark` the dark-mode one; both stand out from their canvas.
 */
#[TypeScript]
final class BrandData extends Data
{
    public function __construct(
        public string $name,
        public ?string $logoUrl,
        public ?string $accent,
        public ?string $accentForeground,
        public ?string $accentDark,
        public ?string $accentDarkForeground,
        public ?string $supportEmail,
        public ?string $supportUrl,
        public bool $whiteLabel,
    ) {}
}
