<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Container\Attributes\Singleton;

/**
 * Common services an agency adds with one click, from
 * resources/catalog/services.json. Their descriptions live in the locale
 * sources under `services.<key>`, so every shipped locale describes them.
 * `google` marks Google's own tags, which answer Consent Mode with
 * cookieless pings (advanced Consent Mode runs only those before consent).
 *
 * @phpstan-type Entry array{
 *     key: string,
 *     name: string,
 *     vendor: string,
 *     google?: bool,
 *     category: string,
 *     privacyPolicyUrl: string,
 *     hosts: array<int, string>,
 *     cookies: array<int, array{name: string, retentionDays: int|null}>,
 *     storage: array<int, array{type: string, key: string}>,
 *     consentMode: array<int, string>,
 *     tcfVendor?: int,
 *     load?: 'tcf',
 * }
 */
#[Singleton]
final class ServiceCatalog
{
    /** @var array<string, Entry>|null */
    private ?array $entries = null;

    /**
     * @return array<string, Entry>
     */
    public function all(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        /** @var array{services: array<int, Entry>} $catalog */
        $catalog = json_decode((string) file_get_contents(resource_path('catalog/services.json')), true, 512, JSON_THROW_ON_ERROR);

        return $this->entries = array_column($catalog['services'], null, 'key');
    }

    /**
     * @return Entry|null
     */
    public function find(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }
}
