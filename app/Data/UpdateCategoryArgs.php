<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `categories.update` takes. The key stays. A fixed
 * category's name and description come from the shipped texts, so they are
 * ignored there.
 */
#[TypeScript]
final class UpdateCategoryArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $id,
        public bool $preselected,
        #[Max(128)]
        public ?string $name = null,
        #[Max(2000)]
        public ?string $description = null,
    ) {}
}
