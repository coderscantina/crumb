<?php

declare(strict_types=1);

namespace App\Mutations\Experiment;

use App\Data\ExperimentData;
use App\Data\IdArgs;
use App\Enums\ExperimentStatus;
use App\Models\Experiment;
use App\Models\Project;
use App\Support\Theme;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Starts a draft experiment. From the next publish on, new visitors see
 * variant b by their share; visitors who already chose keep the banner they
 * know, and nobody is asked again (decision 0017).
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('experiments.start', result: ExperimentData::class)]
final class StartExperiment extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Experiment::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): ExperimentData
    {
        $experiment = $this->lock(Experiment::query()->findOrFail($args->id));

        if ($experiment->status() !== ExperimentStatus::Draft) {
            throw ValidationException::withMessages(['id' => __('experiments.notDraft')]);
        }

        // The project's custom CSS may have changed since the draft was saved.
        $violations = Theme::violations($experiment->themeFor($experiment->project));
        if ($violations !== []) {
            throw ValidationException::withMessages($violations);
        }

        $experiment->started_at = now();
        $experiment->save();

        return ExperimentData::fromModel($experiment);
    }
}
