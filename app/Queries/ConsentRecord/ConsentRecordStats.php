<?php

declare(strict_types=1);

namespace App\Queries\ConsentRecord;

use App\Data\CategoryStatData;
use App\Data\ConsentStatsArgs;
use App\Data\ConsentStatsData;
use App\Data\ExperimentStatsData;
use App\Data\VariantStatData;
use App\Models\Category;
use App\Models\ConsentRecord;
use App\Models\Experiment;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Accept and reject counts per category of a project over the last days,
 * counted in the database: one pass over the project's records in the
 * period, one sum per category. Records arrive past Eloquent, so a new one
 * does not push; the numbers are as fresh as the last subscribe.
 *
 * The latest banner experiment that started is counted over its whole run,
 * not the period: the first answers (records with a variant) of the
 * publications that ran it, one pass grouped by variant (decision 0017).
 *
 * @extends Query<ConsentStatsArgs>
 */
#[ReactiveQuery('consentRecords.stats', result: ConsentStatsData::class)]
final class ConsentRecordStats extends Query
{
    /** Answers each variant needs before a difference is called significant or not. */
    public const int MINIMUM_ANSWERS = 100;

    /** The two-sided 95 % bound of the standard normal distribution. */
    private const float Z_95 = 1.96;

    public static function args(): string
    {
        return ConsentStatsArgs::class;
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
            Dep::eq('consent_records', 'project_id', $args->projectId),
            Dep::eq('categories', 'project_id', $args->projectId),
            Dep::eq('experiments', 'project_id', $args->projectId),
        ];
    }

    public function handle(Data $args): ConsentStatsData
    {
        $since = now()->subDays($args->days);
        $categories = Category::query()
            ->where('project_id', $args->projectId)
            ->where('key', '!=', Category::NECESSARY)
            ->orderBy('position')
            ->get(['key', 'name']);

        $query = ConsentRecord::query()
            ->where('project_id', $args->projectId)
            ->where('created_at', '>=', $since)
            ->selectRaw('count(*) as total');

        foreach ($categories as $index => $category) {
            $path = '$."'.$category->key.'"';
            $query->selectRaw("sum(case when {$this->accepted()} then 1 else 0 end) as accepted_{$index}", [$path])
                ->selectRaw("sum(case when json_extract(choices, ?) is not null then 1 else 0 end) as answered_{$index}", [$path]);
        }

        /** @var array<string, int|string|null> $row */
        $row = (array) $query->toBase()->first();

        return new ConsentStatsData(
            total: (int) $row['total'],
            since: $since->toIso8601String(),
            categories: $categories->values()->map(fn (Category $category, int $index): CategoryStatData => new CategoryStatData(
                key: $category->key,
                name: $category->name,
                accepted: (int) $row["accepted_{$index}"],
                rejected: (int) $row["answered_{$index}"] - (int) $row["accepted_{$index}"],
            ))->all(),
            experiment: $this->experiment($args->projectId, $categories),
        );
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    private function experiment(string $projectId, Collection $categories): ?ExperimentStatsData
    {
        $experiment = Experiment::query()->where('project_id', $projectId)->whereNotNull('started_at')->latest('started_at')->first();

        if ($experiment === null || $experiment->started_at === null) {
            return null;
        }

        $query = DB::table('consent_records')
            ->join('publications', fn (JoinClause $join) => $join
                ->on('publications.project_id', '=', 'consent_records.project_id')
                ->on('publications.config_version', '=', 'consent_records.config_version'))
            ->where('consent_records.project_id', $projectId)
            // No publication of the experiment is older than its start.
            ->where('consent_records.created_at', '>=', $experiment->started_at)
            ->where('publications.experiment_id', $experiment->id)
            ->whereNotNull('consent_records.variant')
            ->groupBy('consent_records.variant')
            ->select('consent_records.variant')
            ->selectRaw('count(*) as answers');

        $all = [];
        $none = [];
        $paths = [];
        foreach ($categories as $index => $category) {
            $paths[$index] = '$."'.$category->key.'"';
            $all[] = $this->accepted();
            $none[] = $this->rejected();
            $query->selectRaw("sum(case when {$this->accepted()} then 1 else 0 end) as accepted_{$index}", [$paths[$index]])
                ->selectRaw("sum(case when json_extract(choices, ?) is not null then 1 else 0 end) as answered_{$index}", [$paths[$index]]);
        }

        if ($paths !== []) {
            $query->selectRaw('sum(case when '.implode(' and ', $all).' then 1 else 0 end) as accepted_all', array_values($paths))
                ->selectRaw('sum(case when '.implode(' and ', $none).' then 1 else 0 end) as rejected_all', array_values($paths));
        }

        /** @var array<string, array<string, int|string|null>> $rows */
        $rows = $query->get()->mapWithKeys(fn (object $row): array => [(string) $row->variant => (array) $row])->all();

        $variants = array_map(function (string $variant) use ($rows, $categories): VariantStatData {
            $row = $rows[$variant] ?? [];
            $answers = (int) ($row['answers'] ?? 0);
            $acceptedAll = (int) ($row['accepted_all'] ?? 0);
            $rejectedAll = (int) ($row['rejected_all'] ?? 0);

            return new VariantStatData(
                variant: $variant,
                answers: $answers,
                acceptedAll: $acceptedAll,
                rejectedAll: $rejectedAll,
                custom: $answers - $acceptedAll - $rejectedAll,
                categories: $categories->values()->map(fn (Category $category, int $index): CategoryStatData => new CategoryStatData(
                    key: $category->key,
                    name: $category->name,
                    accepted: (int) ($row["accepted_{$index}"] ?? 0),
                    rejected: (int) ($row["answered_{$index}"] ?? 0) - (int) ($row["accepted_{$index}"] ?? 0),
                ))->all(),
            );
        }, ['a', 'b']);

        [$a, $b] = $variants;
        $significance = [];
        foreach ($a->categories as $index => $category) {
            $other = $b->categories[$index];
            $significance[$category->key] = $this->significant($category->accepted, $category->accepted + $category->rejected, $other->accepted, $other->accepted + $other->rejected);
        }

        return new ExperimentStatsData(
            id: $experiment->id,
            status: $experiment->status(),
            split: $experiment->split,
            startedAt: $experiment->started_at->toIso8601String(),
            stoppedAt: $experiment->stopped_at?->toIso8601String(),
            minimum: self::MINIMUM_ANSWERS,
            variants: $variants,
            acceptAll: $this->significant($a->acceptedAll, $a->answers, $b->acceptedAll, $b->answers),
            categories: $significance,
        );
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

    /** A choice that is JSON true: SQLite reads it as 1, MySQL and MariaDB as the text `true`. */
    private function accepted(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? 'json_extract(choices, ?) = 1'
            : "json_unquote(json_extract(choices, ?)) = 'true'";
    }

    /** A choice that is JSON false. */
    private function rejected(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? 'json_extract(choices, ?) = 0'
            : "json_unquote(json_extract(choices, ?)) = 'false'";
    }
}
