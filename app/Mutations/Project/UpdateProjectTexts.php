<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\ProjectData;
use App\Data\UpdateProjectTextsArgs;
use App\Models\Category;
use App\Models\Project;
use App\Models\Service;
use App\Support\LocaleSources;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Replaces a project's text overrides in one locale. What is not
 * overridden comes from the shipped sources. A text change never asks
 * visitors again: it changes the version, not the consent scope.
 *
 * @extends Mutation<UpdateProjectTextsArgs>
 */
#[ReactiveMutation('projects.updateTexts', result: ProjectData::class)]
final class UpdateProjectTexts extends Mutation
{
    public static function args(): string
    {
        return UpdateProjectTextsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): ProjectData
    {
        $project = $this->lockVersion(Project::query()->findOrFail($args->id), $args->version);

        if (! in_array($args->locale, $project->locales, true)) {
            throw ValidationException::withMessages(['locale' => __('projects.texts.locale')]);
        }

        $allowed = $this->paths($project);
        $overrides = [];

        foreach ($args->texts as $path => $value) {
            if (! in_array($path, $allowed, true)) {
                throw ValidationException::withMessages(["texts.{$path}" => __('projects.texts.unknown', ['path' => $path])]);
            }

            if ($value !== null && trim($value) !== '') {
                $overrides[$path] = trim($value);
            }
        }

        $texts = $project->texts;
        $texts[$args->locale] = $overrides;
        $project->fill(['texts' => array_filter($texts)])->save();

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }

    /**
     * Every text a project can override.
     *
     * @return array<int, string>
     */
    private function paths(Project $project): array
    {
        return [
            ...array_map(fn (string $key): string => "banner.{$key}", LocaleSources::BANNER_KEYS),
            ...$project->categories->flatMap(fn (Category $category): array => ["categories.{$category->key}.name", "categories.{$category->key}.description"]),
            ...$project->services->map(fn (Service $service): string => "services.{$service->key}.description"),
        ];
    }
}
