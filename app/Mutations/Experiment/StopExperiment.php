<?php

declare(strict_types=1);

namespace App\Mutations\Experiment;

use App\Data\ExperimentData;
use App\Data\IdArgs;
use App\Models\Experiment;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Ends an experiment, or drops a draft. From the next publish on everyone
 * sees the main banner; nobody is asked again. The results stay.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('experiments.stop', result: ExperimentData::class)]
final class StopExperiment extends Mutation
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

        if ($experiment->stopped_at !== null) {
            throw ValidationException::withMessages(['id' => __('experiments.stopped')]);
        }

        $experiment->stopped_at = now();
        $experiment->save();

        return ExperimentData::fromModel($experiment);
    }
}
