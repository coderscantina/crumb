<?php

declare(strict_types=1);

namespace App\Data;

use App\Rules\BoundedString;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Rule;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `categories.create` takes: a custom category with its own texts. */
#[TypeScript]
final class CreateCategoryArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[Regex('/^[a-z][a-z0-9-]{0,31}$/')]
        public string $key,
        #[Rule(new BoundedString(1, 128))]
        public string $name,
        #[Rule(new BoundedString(1, 2000))]
        public string $description,
        public bool $preselected = false,
    ) {}
}
