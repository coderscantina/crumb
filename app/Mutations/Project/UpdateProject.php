<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\ProjectData;
use App\Data\UpdateProjectArgs;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * Changes a project's settings: name, domains, locales, the privacy
 * policy and imprint links, and the domain whose subdomains share one
 * consent. Visitors see it after the next publish.
 *
 * @extends Mutation<UpdateProjectArgs>
 */
#[ReactiveMutation('projects.update', result: ProjectData::class)]
final class UpdateProject extends Mutation
{
    public static function args(): string
    {
        return UpdateProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): ProjectData
    {
        $project = $this->lockVersion(Project::query()->findOrFail($args->id), $args->version);

        $project->fill([
            'name' => $args->name,
            'domains' => array_values($args->domains),
            'default_locale' => $args->defaultLocale,
            'locales' => array_values($args->locales),
            'privacy_policy_url' => $args->privacyPolicyUrl,
            'imprint_url' => $args->imprintUrl,
            'cookie_domain' => $args->cookieDomain,
            ...($args->groupUrl instanceof Optional ? [] : ['group_url' => $args->groupUrl]),
        ])->save();

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
