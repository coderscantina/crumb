<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Actions\Projects\PromoteEnvironment;
use App\Data\CreateEnvironmentProjectArgs;
use App\Data\ProjectData;
use App\Enums\ProjectCopyGroup;
use App\Models\Project;
use App\Support\LocaleSources;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Adds a test environment below a production project (0026): a project of
 * its own with a new key and no domains or cookie domain, for the same
 * client. As a copy it takes every group a promote brings back
 * (PromoteEnvironment::GROUPS) and the links, which a promote leaves alone;
 * empty, it starts like a new project. Nothing is published.
 *
 * @extends Mutation<CreateEnvironmentProjectArgs>
 */
#[ReactiveMutation('projects.createEnvironment', result: ProjectData::class)]
final class CreateEnvironmentProject extends Mutation
{
    public function __construct(
        private readonly LocaleSources $sources,
        private readonly CopyProjectSettings $copy,
    ) {}

    public static function args(): string
    {
        return CreateEnvironmentProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ProjectData
    {
        $production = $this->lock(Project::query()->findOrFail($args->projectId));
        $name = trim($args->name);

        if ($production->isTest()) {
            throw ValidationException::withMessages(['projectId' => __('projects.environments.nested')]);
        }
        if ($production->environments()->where('environment', $name)->exists()) {
            throw ValidationException::withMessages(['name' => __('projects.environments.taken')]);
        }

        $environment = new Project([
            'client_id' => $production->client_id,
            'name' => $production->name,
            'domains' => [],
            'default_locale' => $production->default_locale,
            'locales' => $this->sources->locales(),
            'theme' => [...(new Project)->theme, 'settingsButton' => 'bottom-left'],
        ]);
        $environment->parent_id = $production->id;
        $environment->environment = $name;
        $environment->save();

        if ($args->copy) {
            $this->copy->execute($production, $environment, [...PromoteEnvironment::GROUPS, ProjectCopyGroup::Links]);
        }

        return ProjectData::fromModel($environment->load(ProjectData::WITH));
    }
}
