<?php

declare(strict_types=1);

namespace App\Mutations\Category;

use App\Data\CategoryData;
use App\Data\UpdateCategoryArgs;
use App\Models\Category;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Changes whether a category runs before a choice in opt-out regions, and a
 * custom category's name and description. Necessary always runs.
 *
 * @extends Mutation<UpdateCategoryArgs>
 */
#[ReactiveMutation('categories.update', result: CategoryData::class)]
final class UpdateCategory extends Mutation
{
    public static function args(): string
    {
        return UpdateCategoryArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Category::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): CategoryData
    {
        $category = $this->lock(Category::query()->findOrFail($args->id));

        $category->preselected = $category->key === Category::NECESSARY || $args->preselected;

        if (! $category->isFixed()) {
            $category->name = $args->name ?? $category->name;
            $category->description = $args->description ?? $category->description;
        }

        $category->save();

        return CategoryData::fromModel($category);
    }
}
