<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\ProjectData;
use App\Data\RegionModeData;
use App\Data\UpdateProjectPolicyArgs;
use App\Models\Project;
use App\Support\Regions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * Sets a project's consent policy: the default mode, the mode per region,
 * how many days after a reject and after an accept the banner asks again,
 * and Google Consent Mode, basic or advanced (0023). The EEA, the UK and
 * Switzerland stay opt-in whatever the default (decision 0006), and a TCF
 * project publishes opt-in everywhere.
 *
 * @extends Mutation<UpdateProjectPolicyArgs>
 */
#[ReactiveMutation('projects.updatePolicy', result: ProjectData::class)]
final class UpdateProjectPolicy extends Mutation
{
    public static function args(): string
    {
        return UpdateProjectPolicyArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): ProjectData
    {
        $regions = [];
        foreach ($args->policyRegions as $override) {
            /** @var RegionModeData $override */
            $regions[$override->region] = $override->mode->value;
        }
        ksort($regions);

        $violations = Regions::violations($args->policyDefault, $regions);
        if ($violations !== []) {
            throw ValidationException::withMessages($violations);
        }

        $project = $this->lockVersion(Project::query()->findOrFail($args->id), $args->version);

        $project->fill([
            'policy_default' => $args->policyDefault,
            'policy_regions' => $regions,
            'reask_after_reject_days' => $args->reaskAfterRejectDays,
            ...($args->reaskAfterAcceptDays instanceof Optional ? [] : ['reask_after_accept_days' => $args->reaskAfterAcceptDays]),
            ...($args->consentMode instanceof Optional ? [] : ['consent_mode' => $args->consentMode]),
        ])->save();

        return ProjectData::fromModel($project->load(ProjectData::WITH));
    }
}
