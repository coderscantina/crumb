<?php

declare(strict_types=1);

namespace App\Mutations\Service;

use App\Data\IdArgs;
use App\Models\Service;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Removes a service. Visitors are not asked again for that: they agreed to
 * more than the new config asks.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('services.delete')]
final class DeleteService extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Service::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): null
    {
        $this->lock(Service::query()->findOrFail($args->id))->delete();

        return null;
    }
}
