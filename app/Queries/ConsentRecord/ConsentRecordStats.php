<?php

declare(strict_types=1);

namespace App\Queries\ConsentRecord;

use App\Data\CategoryStatData;
use App\Data\ConsentStatsArgs;
use App\Data\ConsentStatsData;
use App\Models\Category;
use App\Models\ConsentRecord;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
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
 * @extends Query<ConsentStatsArgs>
 */
#[ReactiveQuery('consentRecords.stats', result: ConsentStatsData::class)]
final class ConsentRecordStats extends Query
{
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
        return [Dep::eq('consent_records', 'project_id', $args->projectId), Dep::eq('categories', 'project_id', $args->projectId)];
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
        );
    }

    /** A choice that is JSON true: SQLite reads it as 1, MySQL and MariaDB as the text `true`. */
    private function accepted(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? 'json_extract(choices, ?) = 1'
            : "json_unquote(json_extract(choices, ?)) = 'true'";
    }
}
