<?php

declare(strict_types=1);

namespace App\Mutations\Category;

use App\Data\CategoryData;
use App\Data\CreateCategoryArgs;
use App\Models\Category;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Adds a custom category to a project, after the existing ones. Publishing
 * it changes the consent scope, so visitors are asked again.
 *
 * @extends Mutation<CreateCategoryArgs>
 */
#[ReactiveMutation('categories.create', result: CategoryData::class)]
final class CreateCategory extends Mutation
{
    public static function args(): string
    {
        return CreateCategoryArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): CategoryData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));

        if ($project->categories()->where('key', $args->key)->exists()) {
            throw ValidationException::withMessages(['key' => __('projects.categories.taken')]);
        }

        $category = $project->categories()->create([
            'key' => $args->key,
            'name' => $args->name,
            'description' => $args->description,
            'preselected' => $args->preselected,
            'position' => (int) $project->categories()->max('position') + 1,
        ]);

        return CategoryData::fromModel($category);
    }
}
