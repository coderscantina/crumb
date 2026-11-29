<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ServiceLoad;
use App\Models\Service;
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
}
