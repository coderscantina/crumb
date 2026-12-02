<?php

declare(strict_types=1);

namespace App\Actions\Consent;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Invalidation\Invalidate;

/**
 * Counts consent records into `consent_daily_stats`, the table every
 * statistic reads (docs/consent-records.md, statistics).
 *
 * Records only ever arrive, each with the server's time, so the rollup moves
 * a cursor forward: every record received before `counted_until` is counted,
 * none after it. One step counts the records between the cursor and the end
 * of that UTC day and moves the cursor in the same transaction, so a record
 * is added exactly once, whether a run stops halfway or two runs meet. The
 * first run starts at the oldest record, which makes the backfill the same
 * loop.
 *
 * A step is one grouped read of the window, by mode, region, browser, GPC
 * and choices, folded here into one row per dimension. The read is the same
 * on MySQL, MariaDB and SQLite, because no JSON is taken apart in SQL.
 *
 * Only existing projects are counted: a deleted project's records stay as
 * proof (decision 0016), its statistics go with it (decision 0019). Test
 * environments' records are never counted (0026).
 */
final readonly class RollUpConsentRecords
{
    public const string TABLE = 'consent_daily_stats';

    public const string TOTAL = 'total';

    public const string MODE = 'mode';

    public const string REGION = 'region';

    public const string BROWSER = 'browser';

    public const string CATEGORY = 'category';

    private const string CURSOR = 'consent_rollup_cursor';

    /** Rows per write, and project ids per read of the rows a step adds to. */
    private const int BATCH = 500;

    /**
     * Counts every record received before `$until` that is not counted yet,
     * and answers how many that were. `$until` stays behind the clock in
     * production (the command's `--lag`), so a beacon that took its time
     * between reading the clock and its insert is never skipped.
     */
    public function execute(CarbonImmutable $until): int
    {
        DB::table(self::CURSOR)->insertOrIgnore(['id' => 1]);

        $counted = 0;

        do {
            $step = DB::transaction(fn (): ?int => $this->step($until));
            $counted += $step ?? 0;
        } while ($step !== null);

        // Written past Eloquent, so open dashboards are told by hand.
        if ($counted > 0) {
            Invalidate::table(self::TABLE);
        }

        return $counted;
    }

    /** Empties the statistics and puts the cursor back to the start; the next run counts everything again. */
    public function reset(): void
    {
        DB::transaction(function (): void {
            DB::table(self::TABLE)->delete();
            DB::table(self::CURSOR)->update(['counted_until' => null]);
        });
    }

    /** The time up to which records are counted, null before the first run. */
    public static function countedUntil(): ?CarbonImmutable
    {
        $until = DB::table(self::CURSOR)->value('counted_until');

        return is_string($until) ? CarbonImmutable::parse($until) : null;
    }

    /**
     * What a visitor did with the banner, read off the choices: accepted
     * everything asked (also when nothing was asked), rejected everything,
     * or neither, which is a choice per category or per service.
     *
     * @param  array<string, bool>  $choices
     * @param  bool  $services  whether services were accepted on their own (0028)
     * @return array{accepted: bool, rejected: bool}
     */
    public static function outcome(array $choices, bool $services): array
    {
        $refused = in_array(false, $choices, true);

        return ['accepted' => ! $refused, 'rejected' => $refused && ! $services && ! in_array(true, $choices, true)];
    }

    /** One window, at most the rest of a UTC day. Null once nothing is left before `$until`. */
    private function step(CarbonImmutable $until): ?int
    {
        $cursor = DB::table(self::CURSOR)->where('id', 1)->lockForUpdate()->value('counted_until');
        $from = is_string($cursor) ? CarbonImmutable::parse($cursor) : null;

        $first = DB::table('consent_records')
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->where('created_at', '<', $until)
            ->min('created_at');

        if (! is_string($first)) {
            if ($from === null || $from->lessThan($until)) {
                DB::table(self::CURSOR)->where('id', 1)->update(['counted_until' => $until]);
            }

            return null;
        }

        // Days without a record are skipped in one move.
        $start = CarbonImmutable::parse($first);
        $end = $start->startOfDay()->addDay()->min($until);

        $counted = $this->count($start, $end);
        DB::table(self::CURSOR)->where('id', 1)->update(['counted_until' => $end]);

        return $counted;
    }

    /** Adds the records of `[$start, $end)`, which lies within one UTC day, to that day's rows. */
    private function count(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $groups = DB::table('consent_records')
            ->join('projects', 'projects.id', '=', 'consent_records.project_id')
            ->where('consent_records.created_at', '>=', $start)
            ->where('consent_records.created_at', '<', $end)
            ->where('consent_records.test', false)
            ->groupBy('projects.team_id', 'projects.id', 'consent_records.mode', 'consent_records.region', 'consent_records.browser', 'consent_records.gpc', 'consent_records.choices', DB::raw('consent_records.services is not null'))
            ->selectRaw('projects.team_id, projects.id as project_id, consent_records.mode, consent_records.region, consent_records.browser, consent_records.gpc, consent_records.choices, consent_records.services is not null as in_part, count(*) as records')
            ->cursor();

        /** @var array<string, string> $teams project => team */
        $teams = [];
        /** @var array<string, array<string, array{int, int, int, int}>> $counts project => "dimension segment" => records, accepted, rejected, gpc */
        $counts = [];
        $counted = 0;

        foreach ($groups as $group) {
            $records = (int) $group->records;
            $gpc = (bool) $group->gpc ? $records : 0;
            /** @var array<string, bool> $choices */
            $choices = json_decode((string) $group->choices, true, 2, JSON_THROW_ON_ERROR);
            $outcome = self::outcome($choices, (bool) $group->in_part);
            $whole = [$records, $outcome['accepted'] ? $records : 0, $outcome['rejected'] ? $records : 0, $gpc];

            $project = (string) $group->project_id;
            $teams[$project] = (string) $group->team_id;
            $counted += $records;

            $add = function (string $dimension, string $segment, array $numbers) use (&$counts, $project): void {
                $key = $dimension.' '.$segment;
                $row = $counts[$project][$key] ?? [0, 0, 0, 0];
                $counts[$project][$key] = [$row[0] + $numbers[0], $row[1] + $numbers[1], $row[2] + $numbers[2], $row[3] + $numbers[3]];
            };

            $add(self::TOTAL, '', $whole);
            $add(self::MODE, (string) $group->mode, $whole);
            $add(self::REGION, (string) $group->region, $whole);
            $add(self::BROWSER, (string) $group->browser, $whole);

            foreach ($choices as $category => $accepted) {
                $add(self::CATEGORY, (string) $category, [$records, $accepted ? $records : 0, $accepted ? 0 : $records, $gpc]);
            }
        }

        $day = $start->toDateString();

        foreach (array_chunk(array_keys($counts), self::BATCH) as $projects) {
            // The day's rows so far: a day is counted in as many steps as
            // runs fall into it.
            $existing = DB::table(self::TABLE)->where('day', $day)->whereIn('project_id', $projects)->get();

            foreach ($existing as $row) {
                $key = $row->dimension.' '.$row->segment;

                if (isset($counts[$row->project_id][$key])) {
                    $numbers = $counts[$row->project_id][$key];
                    $counts[$row->project_id][$key] = [$numbers[0] + (int) $row->records, $numbers[1] + (int) $row->accepted, $numbers[2] + (int) $row->rejected, $numbers[3] + (int) $row->gpc];
                }
            }

            $rows = [];

            foreach ($projects as $project) {
                foreach ($counts[$project] as $key => [$records, $accepted, $rejected, $gpc]) {
                    [$dimension, $segment] = explode(' ', (string) $key, 2);
                    $rows[] = [
                        'team_id' => $teams[$project],
                        'project_id' => $project,
                        'dimension' => $dimension,
                        'day' => $day,
                        'segment' => $segment,
                        'records' => $records,
                        'accepted' => $accepted,
                        'rejected' => $rejected,
                        'gpc' => $gpc,
                    ];
                }
            }

            foreach (array_chunk($rows, self::BATCH) as $batch) {
                DB::table(self::TABLE)->upsert($batch, ['project_id', 'dimension', 'day', 'segment'], ['records', 'accepted', 'rejected', 'gpc']);
            }
        }

        return $counted;
    }
}
