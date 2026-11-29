<?php

declare(strict_types=1);

namespace App\Queries\ManagedScript;

use App\Data\ScriptParameterData;
use App\Data\ScriptTemplateData;
use App\Models\Project;
use App\Support\ScriptTemplates;
use App\Support\ServiceCatalog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The script templates: the tags crumb can host, each with the catalogue
 * service it belongs to and the parameters to fill.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('managedScripts.templates', result: ScriptTemplateData::class, list: true)]
final class TemplatesManagedScript extends Query
{
    public function __construct(
        private readonly ScriptTemplates $templates,
        private readonly ServiceCatalog $catalog,
    ) {}

    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Project::class);
    }

    /**
     * @return Collection<int, ScriptTemplateData>
     */
    public function handle(Data $args): mixed
    {
        return collect($this->templates->all())->map(function (array $template): ScriptTemplateData {
            $service = $this->catalog->find($template['service']);

            return new ScriptTemplateData(
                key: $template['key'],
                name: $template['name'],
                service: $template['service'],
                serviceName: $service['name'] ?? $template['service'],
                category: $service['category'] ?? '',
                source: $template['source'],
                note: $template['note'] ?? null,
                parameters: ScriptParameterData::collect($template['parameters']),
            );
        })->sortBy('name')->values();
    }
}
