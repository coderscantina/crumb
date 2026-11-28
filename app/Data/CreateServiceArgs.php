<?php

declare(strict_types=1);

namespace App\Data;

use App\Data\Concerns\ServiceRules;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `services.create` takes. `key` is what `data-crumb` names in
 * the site markup and never changes; `catalogKey` marks a service added from
 * the catalogue, which gives it the shipped descriptions.
 */
#[TypeScript]
final class CreateServiceArgs extends Data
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
        public string $projectId,
        #[Ulid]
        public string $categoryId,
        #[Regex('/^[a-z][a-z0-9-]{0,31}$/')]
        public string $key,
        public ?string $catalogKey,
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
    ) {}
}
