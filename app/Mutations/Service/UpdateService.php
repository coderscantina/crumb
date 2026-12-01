<?php

declare(strict_types=1);

namespace App\Mutations\Service;

use App\Data\ServiceCookieData;
use App\Data\ServiceData;
use App\Data\ServiceStorageData;
use App\Data\UpdateServiceArgs;
use App\Models\Service;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * Edits a service. Its key stays, since site markup names it; moving it to
 * another category changes the consent scope on the next publish.
 *
 * @extends Mutation<UpdateServiceArgs>
 */
#[ReactiveMutation('services.update', result: ServiceData::class)]
final class UpdateService extends Mutation
{
    public static function args(): string
    {
        return UpdateServiceArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Service::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): ServiceData
    {
        $service = $this->lockVersion(Service::query()->findOrFail($args->id), $args->version);

        if (! $service->project->categories()->whereKey($args->categoryId)->exists()) {
            throw ValidationException::withMessages(['categoryId' => __('projects.services.category')]);
        }

        $service->fill([
            'category_id' => $args->categoryId,
            'name' => $args->name,
            'vendor' => $args->vendor,
            'description' => $args->description,
            'privacy_policy_url' => $args->privacyPolicyUrl,
            'hosts' => array_values($args->hosts),
            'cookies' => array_map(fn (ServiceCookieData $cookie): array => $cookie->toArray(), $args->cookies),
            'storage' => array_map(fn (ServiceStorageData $storage): array => $storage->toArray(), $args->storage),
            'consent_mode' => array_values($args->consentMode),
            ...($args->load instanceof Optional ? [] : ['load' => $args->load]),
            ...($args->catalogUpdates instanceof Optional ? [] : ['catalog_updates' => $args->catalogUpdates]),
        ])->save();

        return ServiceData::fromModel($service);
    }
}
