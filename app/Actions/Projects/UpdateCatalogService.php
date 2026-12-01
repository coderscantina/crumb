<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Category;
use App\Models\Service;
use App\Support\ServiceCatalog;

/**
 * Brings a service from the catalogue up to its entry's current version
 * (ServiceCatalog). The entry's name, vendor, privacy policy link and TCF
 * vendor replace the service's; an entry for a site's own cookies names no
 * vendor or link, so the service keeps its own. Hosts, cookies, storage keys
 * and Consent Mode signals become what the service has plus what the entry
 * lists, so additions made by hand stay; a cookie in both takes the entry's
 * retention. A major version also moves the service to the entry's
 * category, when the project has it. Only the draft changes: the update
 * goes live with the next publish, approved like any edit.
 */
final readonly class UpdateCatalogService
{
    public function __construct(private ServiceCatalog $catalog) {}

    /** Leaves a service that is current, or not from the catalogue, as it is. */
    public function execute(Service $service): Service
    {
        $entry = $service->catalog_key !== null ? $this->catalog->newer($service->catalog_key, $service->catalog_version) : null;
        if ($entry === null) {
            return $service;
        }

        if (ServiceCatalog::major($service->catalog_version, $entry['version'])) {
            // Not through the project relation: the scheduler runs without a current team.
            $category = Category::query()->withoutTeamScope()
                ->where('project_id', $service->project_id)
                ->where('key', $entry['category'])
                ->value('id');
            $service->category_id = $category ?? $service->category_id;
        }

        $cookies = collect($service->cookies)->keyBy('name');
        foreach ($entry['cookies'] as $cookie) {
            $cookies->put($cookie['name'], $cookie);
        }

        $service->fill([
            'catalog_version' => $entry['version'],
            'name' => $entry['name'],
            'vendor' => $entry['vendor'] !== '' ? $entry['vendor'] : $service->vendor,
            'privacy_policy_url' => $entry['privacyPolicyUrl'] !== '' ? $entry['privacyPolicyUrl'] : $service->privacy_policy_url,
            'hosts' => array_values(array_unique([...$service->hosts, ...$entry['hosts']])),
            'cookies' => $cookies->values()->all(),
            'storage' => collect([...$service->storage, ...$entry['storage']])
                ->unique(fn (array $item): string => "{$item['type']}:{$item['key']}")
                ->values()
                ->all(),
            'consent_mode' => array_values(array_unique([...$service->consent_mode, ...$entry['consentMode']])),
        ]);
        $service->tcf_vendor = $entry['tcfVendor'] ?? $service->tcf_vendor;
        $service->save();

        return $service;
    }
}
