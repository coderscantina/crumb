<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Branding;
use App\Support\Brand;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A team's own branding as the settings form edits it. Null keeps the install brand. */
#[TypeScript]
final class BrandingData extends Data
{
    public function __construct(
        public ?string $name,
        public ?string $logoUrl,
        public ?string $accent,
        public ?string $supportEmail,
        public ?string $supportUrl,
    ) {}

    /** A team's row, or all nulls for a team without one. */
    public static function of(?Branding $branding): self
    {
        return new self(
            name: $branding?->name,
            logoUrl: $branding === null ? null : Brand::logoUrl($branding),
            accent: $branding?->accent,
            supportEmail: $branding?->support_email,
            supportUrl: $branding?->support_url,
        );
    }
}
