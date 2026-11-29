<?php

declare(strict_types=1);

namespace App\Queries\TcfSetting;

use App\Data\ProjectArgs;
use App\Data\TcfVendorSuggestionData;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\Service;
use App\Models\TcfVendorList;
use App\Support\ServiceCatalog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\Dep;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The vendors the TCF editor offers a project to pick from (0023): Google
 * (755), the vendors its services belong to, by the vendor they are linked
 * to or by the name of their company, and the vendors the last finished
 * scan saw on the site, by the company the Open Cookie Database or the
 * model named for a finding. Offered, never selected, and never the whole
 * list.
 *
 * @extends Query<ProjectArgs>
 */
#[ReactiveQuery('tcfSettings.suggestions', result: TcfVendorSuggestionData::class, list: true)]
final class SuggestionsTcfSetting extends Query
{
    /** Google Advertising Products on the Global Vendor List. */
    public const int GOOGLE = 755;

    public function __construct(private readonly ServiceCatalog $catalog) {}

    public static function args(): string
    {
        return ProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('view', Project::query()->findOrFail($args->projectId));
    }

    /**
     * @return array<int, Dep>
     */
    public function reads(Data $args): array
    {
        return [
            Dep::eq('services', 'project_id', $args->projectId),
            Dep::eq('scans', 'project_id', $args->projectId),
            Dep::table('tcf_vendor_lists'),
        ];
    }

    /**
     * @return Collection<int, TcfVendorSuggestionData>
     */
    public function handle(Data $args): mixed
    {
        $list = TcfVendorList::latest();
        if ($list === null) {
            return collect();
        }

        $active = $list->activeVendors();
        $byName = $list->vendorsByName();
        $suggested = isset($active[self::GOOGLE]) ? [self::GOOGLE => []] : [];

        foreach (Service::query()->where('project_id', $args->projectId)->orderBy('id')->get() as $service) {
            $vendor = $service->tcf_vendor ?? $byName[TcfVendorList::comparable($service->vendor)] ?? null;
            $vendor ??= $this->isGoogle($service) ? self::GOOGLE : null;
            if ($vendor !== null && isset($active[$vendor])) {
                $suggested[$vendor][] = $service->key;
            }
        }

        $found = [];
        foreach ($this->scannedCompanies($args->projectId) as $company) {
            $vendor = $byName[TcfVendorList::comparable($company)] ?? (str_starts_with($company, 'Google') ? self::GOOGLE : null);
            if ($vendor !== null && isset($active[$vendor])) {
                $suggested[$vendor] ??= [];
                $found[$vendor] = true;
            }
        }
        ksort($suggested);

        return collect($suggested)
            ->map(fn (array $services, int $id): TcfVendorSuggestionData => new TcfVendorSuggestionData(
                id: $id,
                name: trim($active[$id]['name']),
                services: $services,
                found: isset($found[$id]),
            ))
            ->values();
    }

    private function isGoogle(Service $service): bool
    {
        $entry = $service->catalog_key !== null ? $this->catalog->find($service->catalog_key) : null;

        return str_starts_with($entry['vendor'] ?? $service->vendor, 'Google');
    }

    /**
     * The companies behind the findings of the project's last finished scan.
     *
     * @return array<int, string>
     */
    private function scannedCompanies(string $projectId): array
    {
        $scan = Scan::query()->where('project_id', $projectId)->where('status', ScanStatus::Done)->orderByDesc('finished_at')->first();
        if ($scan === null) {
            return [];
        }

        return $scan->findings()->get(['ocd', 'ai'])
            ->map(fn (ScanFinding $finding): ?string => $finding->ai['vendor'] ?? $finding->ocd['vendor'] ?? null)
            ->filter(fn (?string $company): bool => $company !== null && $company !== '')
            ->unique()
            ->values()
            ->all();
    }
}
