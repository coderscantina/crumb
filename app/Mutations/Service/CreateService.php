<?php

declare(strict_types=1);

namespace App\Mutations\Service;

use App\Actions\Projects\AddCatalogService;
use App\Data\CreateServiceArgs;
use App\Data\ServiceCookieData;
use App\Data\ServiceData;
use App\Data\ServiceStorageData;
use App\Models\Project;
use App\Support\ServiceCatalog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Adds a service to a project, from the catalogue or by hand. One from the
 * catalogue keeps the entry's TCF vendor and, on a TCF project, its load
 * mode (AddCatalogService::tcf). Publishing it changes the consent scope,
 * so visitors are asked again.
 *
 * @extends Mutation<CreateServiceArgs>
 */
#[ReactiveMutation('services.create', result: ServiceData::class)]
final class CreateService extends Mutation
{
    public function __construct(private readonly ServiceCatalog $catalog) {}

    public static function args(): string
    {
        return CreateServiceArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ServiceData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));

        if ($project->services()->where('key', $args->key)->exists()) {
            throw ValidationException::withMessages(['key' => __('projects.services.taken')]);
        }

        if (! $project->categories()->whereKey($args->categoryId)->exists()) {
            throw ValidationException::withMessages(['categoryId' => __('projects.services.category')]);
        }

        $entry = $args->catalogKey !== null ? $this->catalog->find($args->catalogKey) : null;
        $service = $project->services()->make([
            'category_id' => $args->categoryId,
            'key' => $args->key,
            'catalog_key' => $entry !== null ? $args->catalogKey : null,
            'catalog_version' => $entry['version'] ?? null,
            'name' => $args->name,
            'vendor' => $args->vendor,
            'description' => $args->description,
            'privacy_policy_url' => $args->privacyPolicyUrl,
            'hosts' => array_values($args->hosts),
            'cookies' => array_map(fn (ServiceCookieData $cookie): array => $cookie->toArray(), $args->cookies),
            'storage' => array_map(fn (ServiceStorageData $storage): array => $storage->toArray(), $args->storage),
            'consent_mode' => array_values($args->consentMode),
        ]);
        if ($entry !== null) {
            AddCatalogService::tcf($service, $project, $entry);
        }
        $service->save();

        return ServiceData::fromModel($service);
    }
}
