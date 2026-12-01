<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ServiceLoad;
use App\Models\Project;
use App\Models\Service;
use App\Support\LocaleSources;
use App\Support\ServiceCatalog;
use Illuminate\Validation\ValidationException;

/**
 * Gives a project a catalogue service, in the category the catalogue names,
 * unless it already has one added from that entry. Used where the server
 * adds the service itself: a managed script brings its service along.
 *
 * @phpstan-import-type Entry from ServiceCatalog
 */
final readonly class AddCatalogService
{
    public function __construct(
        private ServiceCatalog $catalog,
        private LocaleSources $sources,
    ) {}

    public function execute(Project $project, string $catalogKey): Service
    {
        $existing = $project->services()->where('catalog_key', $catalogKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        $entry = $this->catalog->find($catalogKey) ?? throw ValidationException::withMessages(['template' => __('projects.scripts.template')]);

        if ($project->services()->where('key', $entry['key'])->exists()) {
            throw ValidationException::withMessages(['template' => __('projects.services.taken')]);
        }

        $category = $project->categories()->where('key', $entry['category'])->first()
            ?? throw ValidationException::withMessages(['template' => __('projects.scripts.category', ['category' => $entry['category']])]);

        $service = $project->services()->make([
            'category_id' => $category->id,
            'key' => $entry['key'],
            'catalog_key' => $entry['key'],
            'catalog_version' => $entry['version'],
            'name' => $entry['name'],
            'vendor' => $entry['vendor'],
            // The English shipped text, as the catalogue offers it; published files use each locale's own.
            'description' => $this->sources->has('en') ? ($this->sources->get('en')['services'][$entry['key']]['description'] ?? $entry['name']) : $entry['name'],
            'privacy_policy_url' => $entry['privacyPolicyUrl'],
            'hosts' => $entry['hosts'],
            'cookies' => $entry['cookies'],
            'storage' => $entry['storage'],
            'consent_mode' => $entry['consentMode'],
        ]);
        self::tcf($service, $project, $entry)->save();

        return $service;
    }

    /**
     * What a catalogue entry says about TCF: the vendor of the Global Vendor
     * List it belongs to, and on a TCF project when it runs. An ad tag that
     * can serve limited ads runs governed by TCF there (0023); everywhere
     * else a service waits for its category.
     *
     * @param  Entry  $entry
     */
    public static function tcf(Service $service, Project $project, array $entry): Service
    {
        $governed = ($entry['load'] ?? null) === ServiceLoad::Tcf->value && ($project->tcfSetting->enabled ?? false);
        $service->tcf_vendor = $entry['tcfVendor'] ?? null;
        $service->load = $governed ? ServiceLoad::Tcf : ServiceLoad::Category;

        return $service;
    }
}
