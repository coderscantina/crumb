<?php

declare(strict_types=1);

namespace App\Mutations\Experiment;

use App\Data\ExperimentData;
use App\Data\IdArgs;
use App\Models\Experiment;
use App\Models\Project;
use App\Support\Theme;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Makes variant b the main banner and ends the experiment: its layout,
 * position and tokens become the project's theme (the custom CSS stays), and
 * its first-layer overrides replace the project's where it has one. Like any
 * theme or text change it reaches visitors with the next publish and asks
 * nobody again.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('experiments.apply', result: ExperimentData::class)]
final class ApplyExperiment extends Mutation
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

        if ($experiment->started_at === null || $experiment->applied_at !== null) {
            throw ValidationException::withMessages(['id' => __('experiments.notApplicable')]);
        }

        $project = $this->lock(Project::query()->findOrFail($experiment->project_id));
        $theme = $experiment->themeFor($project);

        $violations = Theme::violations($theme);
        if ($violations !== []) {
            throw ValidationException::withMessages($violations);
        }

        // Variant b showed its own override, else the project's: the same as
        // its overrides on top of the project's.
        $texts = $project->texts;
        foreach ($experiment->texts as $locale => $overrides) {
            $texts[$locale] = [...$texts[$locale] ?? [], ...$overrides];
        }

        $project->fill(['theme' => $theme, 'texts' => $texts])->save();

        $experiment->stopped_at ??= now();
        $experiment->applied_at = now();
        $experiment->save();

        return ExperimentData::fromModel($experiment);
    }
}
