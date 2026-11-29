<?php

declare(strict_types=1);

namespace App\Mutations\Experiment;

use App\Data\ExperimentData;
use App\Data\SaveExperimentArgs;
use App\Models\Experiment;
use App\Models\Project;
use App\Support\Theme;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Creates a project's experiment draft, or changes the one there is.
 * Variant b passes the same guardrails as the main banner's theme, with the
 * project's own custom CSS. A running experiment no longer changes: its
 * results must compare one design.
 *
 * @extends Mutation<SaveExperimentArgs>
 */
#[ReactiveMutation('experiments.save', result: ExperimentData::class)]
final class SaveExperiment extends Mutation
{
    public static function args(): string
    {
        return SaveExperimentArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ExperimentData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));
        $theme = $args->theme();

        $violations = Theme::violations([...$theme, 'css' => $project->theme['css']]);
        if ($violations !== []) {
            throw ValidationException::withMessages($violations);
        }

        $texts = [];
        foreach ($args->texts as $locale => $overrides) {
            if (! in_array($locale, $project->locales, true)) {
                throw ValidationException::withMessages(['texts' => __('projects.texts.locale')]);
            }

            foreach ($overrides as $path => $value) {
                if (! in_array($path, Experiment::TEXTS, true)) {
                    throw ValidationException::withMessages(["texts.{$locale}.{$path}" => __('projects.texts.unknown', ['path' => $path])]);
                }

                if ($value !== null && trim($value) !== '') {
                    $texts[$locale][$path] = trim($value);
                }
            }
        }

        $experiment = Experiment::query()->where('project_id', $project->id)->whereNull('stopped_at')->first()
            ?? new Experiment(['project_id' => $project->id]);

        if ($experiment->started_at !== null) {
            throw ValidationException::withMessages(['experiment' => __('experiments.running')]);
        }

        $experiment->fill(['split' => $args->split, 'theme' => $theme, 'texts' => $texts])->save();

        return ExperimentData::fromModel($experiment);
    }
}
