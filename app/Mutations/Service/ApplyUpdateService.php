<?php

declare(strict_types=1);

namespace App\Mutations\Service;

use App\Actions\Projects\UpdateCatalogService;
use App\Data\IdArgs;
use App\Data\ServiceData;
use App\Models\Service;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Brings a service from the catalogue up to its entry's current version,
 * a major one included (UpdateCatalogService). The project's draft changes;
 * the update goes live with the next publish.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('services.applyUpdate', result: ServiceData::class)]
final class ApplyUpdateService extends Mutation
{
    public function __construct(private readonly UpdateCatalogService $update) {}

    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Service::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): ServiceData
    {
        return ServiceData::fromModel($this->update->execute($this->lock(Service::query()->findOrFail($args->id))));
    }
}
