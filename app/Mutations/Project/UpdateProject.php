<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\ProjectData;
use App\Data\UpdateProjectArgs;
use App\Models\Project;
use App\Support\Sharing;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Changes a project's settings: name, domains, locales, the privacy
 * policy and imprint links, and how the choice is shared across the
 * domains (decision 0016). Visitors see it after the next publish.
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
        if ($args->cookieDomain !== null && ! Sharing::coversADomain($args->cookieDomain, $args->domains)) {
            throw ValidationException::withMessages(['cookieDomain' => __('projects.sharing.cookieDomain')]);
        }

        $project = $this->lockVersion(Project::query()->findOrFail($args->id), $args->version);

        $project->fill([
            'name' => $args->name,
            'domains' => array_values($args->domains),
            'default_locale' => $args->defaultLocale,
            'locales' => array_values($args->locales),
            'privacy_policy_url' => $args->privacyPolicyUrl,
            'imprint_url' => $args->imprintUrl,
            'cookie_domain' => $args->cookieDomain,
            'link_handoff' => $args->linkHandoff,
        ])->save();

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
