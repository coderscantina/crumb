<?php

declare(strict_types=1);

namespace App\Queries\Project;

use App\Actions\Consent\RollUpConsentRecords;
use App\Data\ProjectConsentArgs;
use App\Data\ProjectConsentData;
use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The projects with the most consent records in the last days, with what
 * visitors chose, the period before and the records over time: every
 * client's projects, or one client's. The ten largest for the dashboard,
 * all of them for the projects list. Read from the daily statistics.
 *
 * @extends Query<ProjectConsentArgs>
 */
#[ReactiveQuery('projects.consent', result: ProjectConsentData::class, list: true)]
final class ListProjectConsent extends Query
{
    private const int LIMIT = 10;

    /** Points of a project's trend line at most. */
    private const int STEPS = 30;

    public static function args(): string
    {
        return ProjectConsentArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $args->clientId !== null
            ? $this->gate($user)->authorize('viewClient', [ConsentRecord::class, Client::query()->findOrFail($args->clientId)])
            : $this->gate($user)->authorize('viewTeam', ConsentRecord::class);
    }

    /**
     * @return array<int, ProjectConsentData>
     */
    public function handle(Data $args): array
    {
        $projects = Project::query()
            ->production()
            ->when($args->clientId !== null, fn ($query) => $query->where('client_id', $args->clientId))
            ->with('client')
            ->get()
            ->keyBy('id');

        if ($projects->isEmpty()) {
            return [];
        }

        $today = CarbonImmutable::now()->startOfDay();
        $from = $today->subDays($args->days - 1);
        $since = $from->toDateString();

        $totals = fn () => DB::table(RollUpConsentRecords::TABLE)->where('dimension', RollUpConsentRecords::TOTAL);

        $largest = $totals()
            ->whereIn('project_id', $projects->keys())
            ->whereBetween('day', [$from->subDays($args->days)->toDateString(), $today->toDateString()])
            ->groupBy('project_id')
            ->selectRaw('project_id,
                sum(case when day >= ? then records else 0 end) as records,
                sum(case when day >= ? then accepted else 0 end) as accepted,
                sum(case when day >= ? then rejected else 0 end) as rejected,
                sum(case when day < ? then records else 0 end) as previous_records,
                sum(case when day < ? then rejected else 0 end) as previous_rejected', array_fill(0, 5, $since))
            ->orderByDesc('records')
            ->orderBy('project_id')
            ->when(! $args->all, fn ($query) => $query->limit(self::LIMIT))
            ->get();

        $steps = min($args->days, self::STEPS);
        $trends = [];

        foreach ($totals()->whereIn('project_id', $largest->pluck('project_id'))->whereBetween('day', [$since, $today->toDateString()])->get(['project_id', 'day', 'records']) as $row) {
            $trends[$row->project_id] ??= array_fill(0, $steps, 0);
            $step = intdiv((int) $from->diffInDays(substr((string) $row->day, 0, 10)) * $steps, $args->days);
            $trends[$row->project_id][$step] += (int) $row->records;
        }

        return $largest
            ->map(fn (object $row): ProjectConsentData => new ProjectConsentData(
                projectId: $row->project_id,
                projectName: $projects[$row->project_id]->name,
                clientName: $projects[$row->project_id]->client->name,
                records: (int) $row->records,
                accepted: (int) $row->accepted,
                rejected: (int) $row->rejected,
                previousRecords: (int) $row->previous_records,
                previousRejected: (int) $row->previous_rejected,
                trend: $trends[$row->project_id] ?? array_fill(0, $steps, 0),
            ))
            ->all();
    }
}
