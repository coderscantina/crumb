<?php

declare(strict_types=1);

namespace App\Mutations\Service;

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
 * Adds a service to a project, from the catalogue or by hand. Publishing it
 * changes the consent scope, so visitors are asked again.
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

        $service = $project->services()->create([
            'category_id' => $args->categoryId,
            'key' => $args->key,
            'catalog_key' => $args->catalogKey !== null && $this->catalog->find($args->catalogKey) !== null ? $args->catalogKey : null,
            'name' => $args->name,
            'vendor' => $args->vendor,
            'description' => $args->description,
            'privacy_policy_url' => $args->privacyPolicyUrl,
            'hosts' => array_values($args->hosts),
            'cookies' => array_map(fn (ServiceCookieData $cookie): array => $cookie->toArray(), $args->cookies),
            'storage' => array_map(fn (ServiceStorageData $storage): array => $storage->toArray(), $args->storage),
            'consent_mode' => array_values($args->consentMode),
        ]);

        return ServiceData::fromModel($service);
    }
}
