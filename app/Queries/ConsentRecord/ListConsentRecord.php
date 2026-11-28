<?php

declare(strict_types=1);

namespace App\Queries\ConsentRecord;

use App\Data\ConsentRecordData;
use App\Data\ConsentRecordPageData;
use App\Data\ListConsentRecordArgs;
use App\Models\ConsentRecord;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * A project's latest consent records, newest first, a page at a time and
 * narrowed like an export. Who may see the project's records may browse
 * them; a client's person only their own client's projects. Records are
 * written past Eloquent, so an open list refreshes on its TTL, not per
 * beacon.
 *
 * @extends Query<ListConsentRecordArgs>
 */
#[ReactiveQuery('consentRecords.list', result: ConsentRecordPageData::class)]
final class ListConsentRecord extends Query
{
    public const int PER_PAGE = 25;

    public static function args(): string
    {
        return ListConsentRecordArgs::class;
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
        return [Dep::eq('consent_records', 'project_id', $args->projectId)];
    }

    public function handle(Data $args): ConsentRecordPageData
    {
        $project = Project::query()->with('client')->findOrFail($args->projectId);
        $date = fn (?string $day): ?Carbon => $day === null ? null : Carbon::createFromFormat('Y-m-d', $day)?->startOfDay();

        // One row past the page says whether another follows.
        $records = ConsentRecord::query()
            ->where('project_id', $project->id)
            ->narrowed($date($args->from), $date($args->to), $args->outcome, $args->region)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($args->page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get()
            ->each(fn (ConsentRecord $record) => $record->setRelation('project', $project));

        return new ConsentRecordPageData(
            data: ConsentRecordData::collect($records->take(self::PER_PAGE)->values()->all()),
            page: $args->page,
            perPage: self::PER_PAGE,
            hasMore: $records->count() > self::PER_PAGE,
        );
    }
}
