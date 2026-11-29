<?php

declare(strict_types=1);

namespace App\Data;

use App\Rules\BoundedString;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Unique;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What runs the worker, such as "github" or "ecs", as `scanner:install` takes it. */
#[TypeScript]
final class CreateScannerInstallationArgs extends Data
{
    public function __construct(
        #[Rule(new BoundedString(1, 64)), Unique('scanner_installations', 'name')]
        public string $name,
    ) {}
}
