<?php

declare(strict_types=1);

namespace App\Data;

use App\Data\Concerns\ServiceRules;
use App\Enums\CatalogUpdates;
use App\Enums\ServiceLoad;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `services.update` takes. The key stays; moving a service to
 * another category changes the consent scope.
 */
#[TypeScript]
final class UpdateServiceArgs extends Data
{
    use ServiceRules;

    /**
     * @param  array<int, string>  $hosts
     * @param  array<int, ServiceCookieData>  $cookies
     * @param  array<int, ServiceStorageData>  $storage
     * @param  array<int, string>  $consentMode
     */
    public function __construct(
        #[Ulid]
        public string $id,
        public int $version,
        #[Ulid]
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
        /** When it runs; `tcf` takes effect only with a TCF vendor (0023). Left out: kept. */
        public ServiceLoad|Optional $load = new Optional,
        /** Whether crumb applies newer minor and patch catalogue versions. Left out: kept. */
        public CatalogUpdates|Optional $catalogUpdates = new Optional,
    ) {}
}
