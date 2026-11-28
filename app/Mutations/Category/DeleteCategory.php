<?php

declare(strict_types=1);

namespace App\Mutations\Category;

use App\Data\IdArgs;
use App\Models\Category;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Removes an empty category. Necessary stays: the config always lists it.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('categories.delete')]
final class DeleteCategory extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Category::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): null
    {
        $category = $this->lock(Category::query()->findOrFail($args->id));

        if ($category->key === Category::NECESSARY) {
            throw ValidationException::withMessages(['id' => __('projects.categories.necessary')]);
        }

        if ($category->services()->exists()) {
            throw ValidationException::withMessages(['id' => __('projects.categories.inUse')]);
        }

        $category->delete();

        return null;
    }
}
