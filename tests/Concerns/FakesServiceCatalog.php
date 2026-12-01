<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Support\ServiceCatalog;

/**
 * Swaps the shipped service catalogue for entries a test writes, so a test
 * can publish a newer version of an entry.
 *
 * @phpstan-import-type Entry from ServiceCatalog
 */
trait FakesServiceCatalog
{
    /**
     * @param  array<int, Entry>  $entries
     */
    protected function fakeCatalog(array $entries): void
    {
        $catalog = new ServiceCatalog;
        (fn () => $this->entries = array_column($entries, null, 'key'))->call($catalog);
        $this->app->instance(ServiceCatalog::class, $catalog);
    }

    /**
     * A catalogue entry `tracker`, analytics up to 1.x and marketing from 2.0.0.
     *
     * @param  array<string, mixed>  $overrides
     * @return Entry
     */
    protected function trackerEntry(string $version, array $overrides = []): array
    {
        /** @var Entry */
        return [
            'key' => 'tracker',
            'version' => $version,
            'changes' => ['1.1.0' => 'Adds api.tracker.example.', '2.0.0' => 'Moves to marketing: it now builds ad audiences.'],
            'name' => 'Tracker',
            'vendor' => 'Tracker Inc.',
            'category' => str_starts_with($version, '1.') ? 'analytics' : 'marketing',
            'privacyPolicyUrl' => 'https://tracker.example/privacy',
            'hosts' => ['cdn.tracker.example', 'api.tracker.example'],
            'cookies' => [['name' => '_t', 'retentionDays' => 30], ['name' => '_t_id', 'retentionDays' => 7]],
            'storage' => [['type' => 'local', 'key' => 'tracker']],
            'consentMode' => ['analytics_storage'],
            ...$overrides,
        ];
    }
}
