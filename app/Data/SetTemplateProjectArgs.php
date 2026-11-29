<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `projects.setTemplate` takes: make the project the team's template, or stop it being one. */
#[TypeScript]
final class SetTemplateProjectArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
        public bool $template,
    ) {}
}
