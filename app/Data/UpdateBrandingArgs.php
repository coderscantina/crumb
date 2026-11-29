<?php

declare(strict_types=1);

namespace App\Data;

use App\Rules\BoundedString;
use App\Rules\UsableAccent;
use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The current team's branding. Null clears a field back to the install brand. */
#[TypeScript]
final class UpdateBrandingArgs extends Data
{
    public function __construct(
        #[Nullable, Rule(new BoundedString(1, 64))]
        public ?string $name,
        #[Nullable, Rule(new UsableAccent)]
        public ?string $accent,
        #[Nullable, Email(Email::RfcValidation), Max(255)]
        public ?string $supportEmail,
        #[Nullable, Max(2048), Rule('url:https,http')]
        public ?string $supportUrl,
    ) {}
}
