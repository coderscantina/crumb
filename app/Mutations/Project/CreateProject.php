<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Data\CreateProjectArgs;
use App\Data\ProjectData;
use App\Models\Client;
use App\Models\Project;
use App\Support\LocaleSources;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Adds a project for one of the agency's clients. It starts with the four
 * fixed categories, every shipped locale, opt-in everywhere, a six month
 * re-ask wait and the default box theme with the settings button bottom
 * left; nothing is published yet. With `copyFrom` it takes the chosen groups
 * of another project of the team, any client, instead (CopyProjectSettings).
 *
 * @extends Mutation<CreateProjectArgs>
 */
#[ReactiveMutation('projects.create', result: ProjectData::class)]
final class CreateProject extends Mutation
{
    public function __construct(
        private readonly LocaleSources $sources,
        private readonly CopyProjectSettings $copy,
    ) {}

    public static function args(): string
    {
        return CreateProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', Project::class);
        // Another team's client is a 404, like any other row of theirs.
        Client::query()->findOrFail($args->clientId);
        if ($args->copyFrom !== null) {
            $this->gate($user)->authorize('copySettings', Project::query()->findOrFail($args->copyFrom));
        }
    }

    public function handle(Data $args): ProjectData
    {
        $from = $args->copyFrom === null ? null : Project::query()->findOrFail($args->copyFrom);
        $project = Project::query()->create([
            'client_id' => $args->clientId,
            'name' => $args->name,
            'domains' => array_values($args->domains),
            'default_locale' => $args->defaultLocale,
            'locales' => $this->sources->locales(),
            'theme' => [...(new Project)->theme, 'settingsButton' => 'bottom-left'],
        ]);

        if ($from !== null) {
            $this->copy->execute($from, $project, $args->copyGroups());
        }

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
