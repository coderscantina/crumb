<?php

declare(strict_types=1);

namespace App\Mutations\Client;

use App\Data\ClientData;
use App\Data\UpdateClientArgs;
use App\Models\Client;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Renames a client or changes its rights. A change of rights applies to its
 * people at once: their next request is checked against the new setting.
 *
 * @extends Mutation<UpdateClientArgs>
 */
#[ReactiveMutation('clients.update', result: ClientData::class)]
final class UpdateClient extends Mutation
{
    public static function args(): string
    {
        return UpdateClientArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Client::query()->findOrFail($args->id));
    }

    public function handle(Data $args): ClientData
    {
        $client = $this->lockVersion(Client::query()->findOrFail($args->id), $args->version);

        $client->fill(['name' => $args->name, 'rights' => $args->rights])->save();

        return ClientData::fromModel($client->loadCount('projects')->load(['memberships.user', 'openInvites']));
    }
}
