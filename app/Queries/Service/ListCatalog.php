<?php

declare(strict_types=1);

namespace App\Queries\Service;

use App\Data\CatalogEntryData;
use App\Data\ServiceCookieData;
use App\Data\ServiceStorageData;
use App\Models\Project;
use App\Support\LocaleSources;
use App\Support\ServiceCatalog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The service catalogue: common services with their vendor, category,
 * hosts, cookies and Consent Mode signals, ready to add to a project.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('services.catalog', result: CatalogEntryData::class, list: true)]
final class ListCatalog extends Query
{
    public function __construct(
        private readonly ServiceCatalog $catalog,
        private readonly LocaleSources $sources,
    ) {}

    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);
    }

    /**
     * @return Collection<int, CatalogEntryData>
     */
    public function handle(Data $args): mixed
    {
        $english = $this->sources->has('en') ? $this->sources->get('en')['services'] : [];

        return collect($this->catalog->all())->map(fn (array $entry): CatalogEntryData => new CatalogEntryData(
            key: $entry['key'],
            name: $entry['name'],
            vendor: $entry['vendor'],
            category: $entry['category'],
            description: $english[$entry['key']]['description'] ?? $entry['name'],
            privacyPolicyUrl: $entry['privacyPolicyUrl'],
            hosts: $entry['hosts'],
            cookies: ServiceCookieData::collect($entry['cookies']),
            storage: ServiceStorageData::collect($entry['storage']),
            consentMode: $entry['consentMode'],
        ))->sortBy('name')->values();
    }
}
