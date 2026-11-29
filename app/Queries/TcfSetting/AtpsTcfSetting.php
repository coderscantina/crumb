<?php

declare(strict_types=1);

namespace App\Queries\TcfSetting;

use App\Data\TcfAtpData;
use App\Models\Project;
use App\Models\TcfList;
use App\Models\TcfVendorList;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * Google's ad tech providers a project can pick for Additional Consent, by
 * ID: on Google's list and not on the current Global Vendor List. None is
 * preselected (0023). Installation-wide data: the same for every team.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('tcfSettings.atps', result: TcfAtpData::class, list: true)]
final class AtpsTcfSetting extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [Dep::table('tcf_lists'), Dep::table('tcf_vendor_lists')];
    }

    /**
     * @return Collection<int, TcfAtpData>
     */
    public function handle(Data $args): mixed
    {
        return collect(TcfList::atps(TcfVendorList::latest()) ?? [])
            ->map(fn (array $atp, int $id): TcfAtpData => new TcfAtpData(id: $id, name: $atp['name'], privacyUrl: $atp['privacyUrl']))
            ->values();
    }
}
