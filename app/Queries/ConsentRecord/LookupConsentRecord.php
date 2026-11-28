<?php

declare(strict_types=1);

namespace App\Queries\ConsentRecord;

use App\Data\ConsentRecordData;
use App\Data\LookupConsentRecordArgs;
use App\Models\ConsentRecord;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Every record of one consent ID in the team, oldest first: the choices a
 * visitor made over time, for answering their data request. A client's
 * person looks up within their own client's projects only.
 *
 * @extends Query<LookupConsentRecordArgs>
 */
#[ReactiveQuery('consentRecords.lookup', result: ConsentRecordData::class, list: true)]
final class LookupConsentRecord extends Query
{
    public static function args(): string
    {
        return LookupConsentRecordArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('lookup', [ConsentRecord::class, $args->clientId]);
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::eq('consent_records', 'consent_id', strtolower($args->consentId))];
    }

    /**
     * @return Collection<int, ConsentRecordData>
     */
    public function handle(Data $args): mixed
    {
        return ConsentRecordData::collect(
            ConsentRecord::query()
                ->where('consent_id', strtolower($args->consentId))
                // Records of a deleted project stay for the operator's export.
                ->whereHas('project')
                ->when($args->clientId !== null, fn ($query) => $query->whereHas('project', fn ($project) => $project->where('client_id', $args->clientId)))
                ->with('project.client')
                ->orderBy('id')
                ->limit(100)
                ->get(),
        );
    }
}
