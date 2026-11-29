<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Consent\ExportConsentRecords;
use App\Models\ConsentRecord;
use App\Models\Team;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The operator's export of a team's consent records (decision 0016): the
 * only way to the records of a deleted team, which stay until their
 * retention runs out. Without a team id it lists the deleted teams whose
 * records remain. The CSV has the admin export's columns.
 */
class ExportConsentRecordsCommand extends Command
{
    protected $signature = 'consent:export
        {team? : The team id; leave out to list deleted teams with records}
        {--from= : First UTC day, YYYY-MM-DD}
        {--to= : Last UTC day, YYYY-MM-DD}
        {--output= : Write the CSV to this file instead of standard output}';

    protected $description = 'Export a team\'s consent records as CSV, deleted teams included';

    public function handle(ExportConsentRecords $export): int
    {
        $teamId = $this->argument('team');

        if (! is_string($teamId)) {
            return $this->listDeletedTeams();
        }

        $from = $this->day('from');
        $to = $this->day('to');

        if ($from === false || $to === false) {
            $this->components->error('--from and --to take a day as YYYY-MM-DD.');

            return self::INVALID;
        }

        if (! ConsentRecord::query()->withoutTeamScope()->where('team_id', $teamId)->exists()) {
            $this->components->error("No consent records for team {$teamId}.");

            return self::FAILURE;
        }

        $output = $this->option('output');
        $export->writeTeamCsv($teamId, is_string($output) ? $output : 'php://stdout', $from, $to);

        if (is_string($output)) {
            $this->components->info("Wrote {$output}.");
        }

        return self::SUCCESS;
    }

    private function listDeletedTeams(): int
    {
        $rows = DB::table('consent_records')
            ->whereNotIn('team_id', Team::query()->select('id'))
            ->groupBy('team_id')
            ->orderBy('team_id')
            ->get(['team_id', DB::raw('count(*) as records'), DB::raw('min(created_at) as first'), DB::raw('max(created_at) as last')])
            ->map(fn (object $row): array => (array) $row)
            ->all();

        if ($rows === []) {
            $this->components->info('No deleted team has consent records left.');

            return self::SUCCESS;
        }

        $this->table(['Team', 'Records', 'First', 'Last'], $rows);

        return self::SUCCESS;
    }

    /** The option as the start of a UTC day, null when left out, false when it is no day. */
    private function day(string $option): Carbon|false|null
    {
        $value = $this->option($option);

        if (! is_string($value)) {
            return null;
        }

        try {
            $day = Carbon::createFromFormat('!Y-m-d', $value, 'UTC');
        } catch (Throwable) {
            return false;
        }

        return $day !== null && $day->format('Y-m-d') === $value ? $day : false;
    }
}
