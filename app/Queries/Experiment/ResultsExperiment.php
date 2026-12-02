<?php

declare(strict_types=1);

namespace App\Queries\Experiment;

use App\Actions\Consent\RollUpConsentRecords;
use App\Data\ExperimentCategoryData;
use App\Data\ExperimentResultsArgs;
use App\Data\ExperimentRunData;
use App\Data\ExperimentStatsData;
use App\Data\ProjectExperimentStatsData;
use App\Data\VariantStatData;
use App\Models\Category;
use App\Models\ConsentRecord;
use App\Models\Experiment;
use App\Models\Project;
use App\Models\Publication;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The results of one banner experiment of a project, the latest that
 * started unless `experimentId` names an earlier one, over its whole run
 * (decision 0024): the first answers, records with a variant,
 * of the config versions that ran it. Read from the records, not the daily
 * rollup, which knows no variants; grouped by variant and choices, so the
 * database returns one row per distinct answer and the counting happens
 * here, with the rollup's own rule for accept all and reject all.
 *
 * Beacons write past Eloquent and push nothing; the results are computed
 * again whenever `consent:rollup` counts the project's new records, like the
 * statistics, and when the experiment or a publication changes.
 *
 * @extends Query<ExperimentResultsArgs>
 */
#[ReactiveQuery('experiments.results', result: ProjectExperimentStatsData::class)]
final class ResultsExperiment extends Query
{
    /** Answers each variant needs before a difference is called significant or not. */
    public const int MINIMUM_ANSWERS = 100;

    /** The two-sided critical value of the standard normal distribution at 95 %. */
    private const float Z_95 = 1.959964;

    public static function args(): string
    {
        return ExperimentResultsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewProject', [ConsentRecord::class, Project::query()->findOrFail($args->projectId)]);
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [
            Dep::eq('experiments', 'project_id', $args->projectId),
            Dep::eq('publications', 'project_id', $args->projectId),
            // The rollup counts new records every few minutes, so the results follow the statistics.
            Dep::eq(RollUpConsentRecords::TABLE, 'project_id', $args->projectId),
        ];
    }

    public function handle(Data $args): ProjectExperimentStatsData
    {
        $started = Experiment::query()
            ->with('auditEntries.actor')
            ->where('project_id', $args->projectId)
            ->whereNotNull('started_at')
            ->latest('started_at')
            ->orderByDesc('id')
            ->get();
        $experiment = $args->experimentId === null ? $started->first() : $started->firstWhere('id', $args->experimentId);

        return new ProjectExperimentStatsData(
            projectId: $args->projectId,
            results: $experiment === null ? null : $this->results($experiment),
            experiments: $started->map(ExperimentRunData::fromModel(...))->all(),
        );
    }

    private function results(Experiment $experiment): ExperimentStatsData
    {
        $versions = Publication::query()->where('project_id', $experiment->project_id)->where('experiment_id', $experiment->id)->whereNotNull('config_version')->pluck('config_version');

        $groups = $versions->isEmpty() ? collect() : DB::table('consent_records')
            ->where('project_id', $experiment->project_id)
            ->whereIn('config_version', $versions)
            ->whereNotNull('variant')
            ->groupBy('variant', 'choices', DB::raw('services is not null'))
            ->selectRaw('variant, choices, services is not null as in_part, count(*) as records')
            ->get();

        $counts = ['a' => $this->empty(), 'b' => $this->empty()];
        foreach ($groups as $group) {
            $records = (int) $group->records;
            /** @var array<string, bool> $choices */
            $choices = json_decode((string) $group->choices, true, 2, JSON_THROW_ON_ERROR);
            $outcome = RollUpConsentRecords::outcome($choices, (bool) $group->in_part);
            $count = &$counts[$group->variant === 'b' ? 'b' : 'a'];
            $count['answers'] += $records;
            $count['acceptedAll'] += $outcome['accepted'] ? $records : 0;
            $count['rejectedAll'] += $outcome['rejected'] ? $records : 0;
            foreach ($choices as $category => $accepted) {
                $count['answered'][$category] = ($count['answered'][$category] ?? 0) + $records;
                $count['accepted'][$category] = ($count['accepted'][$category] ?? 0) + ($accepted ? $records : 0);
            }
            unset($count);
        }

        [$a, $b] = array_map(fn (string $variant): VariantStatData => new VariantStatData(
            variant: $variant,
            answers: $counts[$variant]['answers'],
            acceptedAll: $counts[$variant]['acceptedAll'],
            rejectedAll: $counts[$variant]['rejectedAll'],
            custom: $counts[$variant]['answers'] - $counts[$variant]['acceptedAll'] - $counts[$variant]['rejectedAll'],
            answered: $counts[$variant]['answered'],
            accepted: $counts[$variant]['accepted'],
        ), ['a', 'b']);

        $categories = Category::query()
            ->where('project_id', $experiment->project_id)
            ->where('key', '!=', Category::NECESSARY)
            ->orderBy('position')
            ->orderBy('key')
            ->get(['key', 'name'])
            ->map(fn (Category $category): ExperimentCategoryData => new ExperimentCategoryData(
                key: $category->key,
                name: $category->name,
                significant: $this->significant($a->accepted[$category->key] ?? 0, $a->answered[$category->key] ?? 0, $b->accepted[$category->key] ?? 0, $b->answered[$category->key] ?? 0),
            ));

        return new ExperimentStatsData(
            id: $experiment->id,
            status: $experiment->status(),
            split: $experiment->split,
            startedAt: $experiment->started_at?->toIso8601String(),
            stoppedAt: $experiment->stopped_at?->toIso8601String(),
            minimum: self::MINIMUM_ANSWERS,
            variants: [$a, $b],
            acceptAll: $this->significant($a->acceptedAll, $a->answers, $b->acceptedAll, $b->answers),
            categories: $categories->values()->all(),
        );
    }

    /** @return array{answers: int, acceptedAll: int, rejectedAll: int, answered: array<string, int>, accepted: array<string, int>} */
    private function empty(): array
    {
        return ['answers' => 0, 'acceptedAll' => 0, 'rejectedAll' => 0, 'answered' => [], 'accepted' => []];
    }

    /**
     * A two-proportion z-test of `hitsA / totalA` against `hitsB / totalB` at
     * 95 %, two-sided. Null while either side has fewer than the minimum.
     */
    private function significant(int $hitsA, int $totalA, int $hitsB, int $totalB): ?bool
    {
        if (min($totalA, $totalB) < self::MINIMUM_ANSWERS) {
            return null;
        }

        $pooled = ($hitsA + $hitsB) / ($totalA + $totalB);
        $error = sqrt($pooled * (1 - $pooled) * (1 / $totalA + 1 / $totalB));

        return $error > 0 && abs($hitsA / $totalA - $hitsB / $totalB) / $error >= self::Z_95;
    }
}
