<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Service;
use App\Support\LocaleSources;
use App\Support\ServiceCatalog;
use Illuminate\Validation\ValidationException;

/**
 * Gives a project a catalogue service, in the category the catalogue names,
 * unless it already has one added from that entry. Used where the server
 * adds the service itself: a managed script brings its service along.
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

        return $project->services()->create([
            'category_id' => $category->id,
            'key' => $entry['key'],
            'catalog_key' => $entry['key'],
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
    }
}
