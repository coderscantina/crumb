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
 * An entry for a site's own cookies (a session, a language choice) has an
 * empty `vendor` and `privacyPolicyUrl`: the admin fills in the project's
 * client and privacy policy when it adds one (entryForProject).
 *
 * Every entry has a semantic `version`, and `changes` names in one sentence
 * what each version after 1.0.0 changed. A project's service remembers the
 * version it was copied from, and UpdateCatalogService brings it up to a
 * newer one. The parts mean:
 *
 * - MAJOR: what a visitor agrees to changes, its category or its purpose.
 *   Never applied without a person.
 * - MINOR: adds hosts, cookies, storage keys or Consent Mode signals.
 * - PATCH: corrections that add nothing, such as a retention, the privacy
 *   policy link, the name or the vendor. Published by crumb itself when the
 *   project has nothing else waiting (decision 0027).
 *
 * services.lock.json holds each entry's version and a hash of the rest, so a
 * test fails when an entry changes without a new version.
 * `php artisan catalog:lock` rewrites it after the version went up.
 *
 * @phpstan-type Entry array{
 *     key: string,
 *     version: string,
 *     changes?: array<string, string>,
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
 * @phpstan-type Lock array<string, array{version: string, hash: string}>
 */
#[Singleton]
final class ServiceCatalog
{
    public const string SEMVER = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/';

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

    /**
     * The entry a service copied from `$key` at `$version` can be updated
     * to, or null when it is current or the entry is gone. A service from
     * before versions were kept counts as 1.0.0.
     *
     * @return Entry|null
     */
    public function newer(string $key, ?string $version): ?array
    {
        $entry = $this->find($key);

        return $entry !== null && version_compare($entry['version'], $version ?? '1.0.0', '>') ? $entry : null;
    }

    /** Whether going from `$from` to `$to` changes the major version. */
    public static function major(?string $from, string $to): bool
    {
        return (int) explode('.', $from ?? '1.0.0')[0] < (int) explode('.', $to)[0];
    }

    /** Whether going from `$from` to `$to` is a patch: major and minor stay. */
    public static function patch(?string $from, string $to): bool
    {
        return array_slice(explode('.', $from ?? '1.0.0'), 0, 2) === array_slice(explode('.', $to), 0, 2);
    }

    /**
     * What the versions after `$version` changed, oldest first.
     *
     * @param  Entry  $entry
     * @return array<string, string>
     */
    public static function changesSince(array $entry, ?string $version): array
    {
        $changes = array_filter(
            $entry['changes'] ?? [],
            fn (string $at): bool => version_compare($at, $version ?? '1.0.0', '>'),
            ARRAY_FILTER_USE_KEY,
        );
        uksort($changes, version_compare(...));

        return $changes;
    }

    /**
     * Each entry's version and the hash of everything else in it, as
     * services.lock.json should hold them.
     *
     * @return Lock
     */
    public function lock(): array
    {
        return array_map(fn (array $entry): array => [
            'version' => $entry['version'],
            'hash' => self::hash($entry),
        ], $this->all());
    }

    /**
     * services.lock.json as it is.
     *
     * @return Lock
     */
    public static function locked(): array
    {
        $path = self::lockPath();

        /** @var Lock */
        return is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public static function lockPath(): string
    {
        return resource_path('catalog/services.lock.json');
    }

    /**
     * The entries whose content differs from the lock while their version
     * does not, by key: they need a new version first.
     *
     * @return array<int, string>
     */
    public function unversioned(): array
    {
        $locked = self::locked();

        return array_keys(array_filter(
            $this->lock(),
            fn (array $now, string $key): bool => isset($locked[$key])
                && $locked[$key]['hash'] !== $now['hash']
                && $locked[$key]['version'] === $now['version'],
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * The entry without `version` and `changes`, as sorted JSON, hashed:
     * formatting and key order count for nothing.
     *
     * @param  Entry  $entry
     */
    private static function hash(array $entry): string
    {
        unset($entry['version'], $entry['changes']);

        $sort = function (mixed $node) use (&$sort): mixed {
            if (! is_array($node)) {
                return $node;
            }
            if (! array_is_list($node)) {
                ksort($node);
            }

            return array_map($sort, $node);
        };

        return hash('sha256', json_encode($sort($entry), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
