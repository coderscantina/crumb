<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\CatalogUpdates;
use App\Enums\ServiceLoad;
use App\Models\Service;
use App\Support\ServiceCatalog;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A service in the services editor, with what the config lists for it. */
#[TypeScript]
final class ServiceData extends Data
{
    /**
     * @param  array<int, string>  $hosts
     * @param  array<int, ServiceCookieData>  $cookies
     * @param  array<int, ServiceStorageData>  $storage
     * @param  array<int, string>  $consentMode
     */
    public function __construct(
        public string $id,
        public string $key,
        public ?string $catalogKey,
        /** The catalogue entry's version it holds; null for a service by hand. */
        public ?string $catalogVersion,
        public CatalogUpdates $catalogUpdates,
        /** A newer version of its catalogue entry, when there is one. */
        public ?CatalogUpdateData $catalogUpdate,
        public string $categoryId,
        public string $name,
        public string $vendor,
        public string $description,
        public string $privacyPolicyUrl,
        public array $hosts,
        #[DataCollectionOf(ServiceCookieData::class)]
        public array $cookies,
        #[DataCollectionOf(ServiceStorageData::class)]
        public array $storage,
        public array $consentMode,
        public ServiceLoad $load,
        /** The vendor of the Global Vendor List it belongs to, set in the TCF tab. */
        public ?int $tcfVendor,
        public int $version,
    ) {}

    public static function fromModel(Service $service): self
    {
        return new self(
            id: $service->id,
            key: $service->key,
            catalogKey: $service->catalog_key,
            catalogVersion: $service->catalog_version,
            catalogUpdates: $service->catalog_updates,
            catalogUpdate: self::update($service),
            categoryId: $service->category_id,
            name: $service->name,
            vendor: $service->vendor,
            description: $service->description,
            privacyPolicyUrl: $service->privacy_policy_url,
            hosts: $service->hosts,
            cookies: ServiceCookieData::collect($service->cookies),
            storage: ServiceStorageData::collect($service->storage),
            consentMode: $service->consent_mode,
            load: $service->load,
            tcfVendor: $service->tcf_vendor,
            version: $service->currentVersion(),
        );
    }

    private static function update(Service $service): ?CatalogUpdateData
    {
        $entry = $service->catalog_key !== null ? app(ServiceCatalog::class)->newer($service->catalog_key, $service->catalog_version) : null;

        return $entry === null ? null : new CatalogUpdateData(
            version: $entry['version'],
            major: ServiceCatalog::major($service->catalog_version, $entry['version']),
            changes: ServiceCatalog::changesSince($entry, $service->catalog_version),
        );
    }
}
