<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Projects\CopyProjectSettings;
use App\Data\CreateProjectArgs;
use App\Data\ProjectData;
use App\Enums\ProjectSection;
use App\Models\Client;
use App\Models\Project;
use App\Support\Hosted;
use App\Support\LocaleSources;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Adds a project for one of the agency's clients. It starts with the four
 * fixed categories, every shipped locale, opt-in everywhere, a six month
 * re-ask wait and the default box theme, or with the settings of the
 * project it starts from; nothing is published yet.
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

        if ($args->sourceId !== null) {
            $this->gate($user)->authorize('copySettings', Project::query()->findOrFail($args->sourceId));
        }
    }

    public function handle(Data $args): ProjectData
    {
        // Hosted fair use (decision 0013). Counted in the team's scope.
        $limit = Hosted::projectLimit();
        if ($limit !== null && Project::query()->count() >= $limit) {
            throw ValidationException::withMessages(['name' => __('hosted.limits.projects', ['limit' => $limit])]);
        }

        $project = Project::query()->create([
            'client_id' => $args->clientId,
            'name' => $args->name,
            'domains' => array_values($args->domains),
            'default_locale' => $args->defaultLocale,
            'locales' => $this->sources->locales(),
        ]);

        if ($args->sourceId !== null) {
            $sections = ProjectSection::shared();
            if ($args->copyLinks) {
                $sections[] = ProjectSection::Links;
            }
            $this->copy->execute(Project::query()->findOrFail($args->sourceId), $project, $sections);
        }

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
