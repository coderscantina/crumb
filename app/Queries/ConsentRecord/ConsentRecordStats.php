<?php

declare(strict_types=1);

namespace App\Queries\ConsentRecord;

use App\Actions\Consent\RollUpConsentRecords;
use App\Data\ConsentSegmentData;
use App\Data\ConsentSeriesData;
use App\Data\ConsentStatsArgs;
use App\Data\ConsentStatsData;
use App\Models\Category;
use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Consent statistics of a project, a client or the whole team over the last
 * days, next to the same number of days before: records per day with what
 * visitors did with the banner, and the period by category, mode, region
 * and browser.
 *
 * Read from `consent_daily_stats`, never from the records, so a year costs
 * two reads of a few thousand rows whatever the number of records. The
 * numbers reach as far as `consent:rollup` has counted, and a rollup that
 * added something pushes them to open pages.
 *
 * @extends Query<ConsentStatsArgs>
 */
#[ReactiveQuery('consentRecords.stats', result: ConsentStatsData::class)]
final class ConsentRecordStats extends Query
{
    /** Regions sent; the client folds what is left of the total into "other". */
    private const int REGIONS = 12;

    public static function args(): string
    {
        return ConsentStatsArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        match (true) {
            $args->projectId !== null => $this->gate($user)->authorize('viewProject', [ConsentRecord::class, Project::query()->findOrFail($args->projectId)]),
            $args->clientId !== null => $this->gate($user)->authorize('viewClient', [ConsentRecord::class, Client::query()->findOrFail($args->clientId)]),
            default => $this->gate($user)->authorize('viewTeam', ConsentRecord::class),
        };
    }

    public function handle(Data $args): ConsentStatsData
    {
        $projects = Project::query()
            ->when($args->projectId !== null, fn ($query) => $query->whereKey($args->projectId))
            ->when($args->projectId === null && $args->clientId !== null, fn ($query) => $query->where('client_id', $args->clientId))
            ->when($args->projectId === null, fn ($query) => $query->production())
            ->pluck('id');

        $today = CarbonImmutable::now()->startOfDay();
        $from = $today->subDays($args->days - 1);
        $before = $from->subDays($args->days);

        $stats = fn () => DB::table(RollUpConsentRecords::TABLE)
            ->whereIn('project_id', $projects)
            ->whereBetween('day', [$before->toDateString(), $today->toDateString()]);

        /** @var Collection<string, object{records: int|string, accepted: int|string, rejected: int|string, gpc: int|string}> $days */
        $days = $projects->isEmpty() ? collect() : $stats()
            ->where('dimension', RollUpConsentRecords::TOTAL)
            ->groupBy('day')
            ->selectRaw('day, sum(records) as records, sum(accepted) as accepted, sum(rejected) as rejected, sum(gpc) as gpc')
            ->get()
            ->keyBy(fn (object $row): string => substr((string) $row->day, 0, 10));

        // Each sum once for the period and once for the days before it.
        $sums = collect(['records', 'accepted', 'rejected'])->flatMap(fn (string $measure): array => [
            "sum(case when day >= ? then {$measure} else 0 end) as {$measure}",
            "sum(case when day < ? then {$measure} else 0 end) as previous_{$measure}",
        ]);

        $segments = $projects->isEmpty() ? collect() : $stats()
            ->whereIn('dimension', [RollUpConsentRecords::CATEGORY, RollUpConsentRecords::MODE, RollUpConsentRecords::REGION, RollUpConsentRecords::BROWSER])
            ->groupBy('dimension', 'segment')
            ->selectRaw('dimension, segment, '.$sums->implode(', '), array_fill(0, $sums->count(), $from->toDateString()))
            ->get()
            ->groupBy('dimension');

        $largest = fn (string $dimension): array => $this->segments($segments->get($dimension, collect()))
            ->where('records', '>', 0)
            ->sortBy([['records', 'desc'], ['segment', 'asc']])
            ->values()
            ->all();

        return new ConsentStatsData(
            from: $from->toDateString(),
            days: $args->days,
            countedUntil: RollUpConsentRecords::countedUntil()?->toIso8601String(),
            current: $this->series($days, $from, $args->days),
            previous: $this->series($days, $before, $args->days),
            categories: $this->categories($projects, $this->segments($segments->get(RollUpConsentRecords::CATEGORY, collect()))),
            modes: $largest(RollUpConsentRecords::MODE),
            regions: array_slice($largest(RollUpConsentRecords::REGION), 0, self::REGIONS),
            browsers: $largest(RollUpConsentRecords::BROWSER),
        );
    }

    /**
     * @param  Collection<string, object{records: int|string, accepted: int|string, rejected: int|string, gpc: int|string}>  $days
     */
    private function series(Collection $days, CarbonImmutable $from, int $length): ConsentSeriesData
    {
        $series = ['records' => [], 'accepted' => [], 'rejected' => [], 'gpc' => []];

        for ($offset = 0; $offset < $length; $offset++) {
            $day = $days->get($from->addDays($offset)->toDateString());

            foreach (array_keys($series) as $measure) {
                $series[$measure][] = (int) ($day->{$measure} ?? 0);
            }
        }

        return new ConsentSeriesData(...$series);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, ConsentSegmentData>
     */
    private function segments(Collection $rows): Collection
    {
        return $rows->map(fn (object $row): ConsentSegmentData => new ConsentSegmentData(
            segment: (string) $row->segment,
            name: null,
            records: (int) $row->records,
            accepted: (int) $row->accepted,
            rejected: (int) $row->rejected,
            previousRecords: (int) $row->previous_records,
            previousAccepted: (int) $row->previous_accepted,
            previousRejected: (int) $row->previous_rejected,
        ))->values();
    }

    /**
     * The categories the projects ask about today in the banner's order,
     * counted or not, then whatever else was answered in the period (a
     * category since deleted).
     *
     * @param  Collection<int, string>  $projects
     * @param  Collection<int, ConsentSegmentData>  $counted
     * @return array<int, ConsentSegmentData>
     */
    private function categories(Collection $projects, Collection $counted): array
    {
        $counted = $counted->keyBy('segment');
        $asked = Category::query()
            ->whereIn('project_id', $projects)
            ->where('key', '!=', Category::NECESSARY)
            ->orderBy('position')
            ->orderBy('key')
            ->get(['key', 'name'])
            ->groupBy('key')
            ->map(fn (Collection $same): ?string => $same->pluck('name')->filter()->first());

        $categories = [];

        foreach ($asked as $key => $name) {
            $category = $counted->pull($key) ?? new ConsentSegmentData((string) $key, null, 0, 0, 0, 0, 0, 0);
            $category->name = $name;
            $categories[] = $category;
        }

        return [...$categories, ...$counted->where('records', '>', 0)->sortBy('segment')->values()->all()];
    }
}
