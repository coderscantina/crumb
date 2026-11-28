<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Category;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A category in the services editor. `name` and `description` are null for
 * the fixed four, whose texts come from the shipped sources.
 */
#[TypeScript]
final class CategoryData extends Data
{
    public function __construct(
        public string $id,
        public string $key,
        public ?string $name,
        public ?string $description,
        public bool $preselected,
        public bool $fixed,
    ) {}

    public static function fromModel(Category $category): self
    {
        return new self(
            id: $category->id,
            key: $category->key,
            name: $category->name,
            description: $category->description,
            preselected: $category->key === Category::NECESSARY || $category->preselected,
            fixed: $category->isFixed(),
        );
    }
}
