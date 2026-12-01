<?php

declare(strict_types=1);

namespace Tests\Feature\Service;

use App\Support\ServiceCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The shipped catalogue against services.lock.json: an entry that changed
 * needs a new version, and the lock is rewritten with `catalog:lock`.
 */
#[CoversClass(ServiceCatalog::class)]
final class CatalogVersionsTest extends TestCase
{
    #[Test]
    public function every_entry_has_a_semantic_version_its_lock_agrees_with(): void
    {
        $catalog = app(ServiceCatalog::class);
        $locked = ServiceCatalog::locked();

        foreach ($catalog->all() as $key => $entry) {
            $this->assertMatchesRegularExpression(ServiceCatalog::SEMVER, $entry['version'], "{$key}: the version is not MAJOR.MINOR.PATCH");

            foreach (array_keys($entry['changes'] ?? []) as $version) {
                $this->assertMatchesRegularExpression(ServiceCatalog::SEMVER, (string) $version, "{$key}: a version in `changes` is not MAJOR.MINOR.PATCH");
                $this->assertTrue(version_compare((string) $version, $entry['version'], '<='), "{$key}: `changes` names {$version}, past the entry's version");
            }

            if (isset($locked[$key])) {
                $this->assertTrue(version_compare($entry['version'], $locked[$key]['version'], '>='), "{$key}: the version went down");
            }
        }

        $this->assertSame([], $catalog->unversioned(), 'Changed without a new version (docs/managed-scripts.md#catalogue-versions)');
        $this->assertSame($catalog->lock(), $locked, 'services.lock.json is stale: run php artisan catalog:lock');
    }
}
