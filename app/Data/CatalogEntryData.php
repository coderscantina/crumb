<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A common service the editor adds with one click. `description` is the
 * English shipped text, a starting point; the published files use each
 * locale's own.
 */
#[TypeScript]
final class CatalogEntryData extends Data
{
    /**
     * @param  array<int, string>  $hosts
     * @param  array<int, ServiceCookieData>  $cookies
     * @param  array<int, ServiceStorageData>  $storage
     * @param  array<int, string>  $consentMode
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $vendor,
        public string $category,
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
