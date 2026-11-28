<?php

declare(strict_types=1);

namespace App\Queries\TcfSetting;

use App\Data\TcfVendorData;
use App\Models\Project;
use App\Models\TcfVendorList;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The vendors of the newest Global Vendor List that a project can select,
 * by ID. Installation-wide data: the same for every team.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('tcfSettings.vendors', result: TcfVendorData::class, list: true)]
final class VendorsTcfSetting extends Query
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
     * @return Collection<int, TcfVendorData>
     */
    public function handle(Data $args): mixed
    {
        return collect(TcfVendorList::latest()?->activeVendors() ?? [])
            ->map(fn (array $vendor): TcfVendorData => new TcfVendorData(id: $vendor['id'], name: trim($vendor['name'])))
            ->values();
    }
}
