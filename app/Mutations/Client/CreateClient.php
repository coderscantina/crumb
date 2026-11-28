<?php

declare(strict_types=1);

namespace App\Mutations\Client;

use App\Data\ClientData;
use App\Data\CreateClientArgs;
use App\Models\Client;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Adds a client of the agency, with the rights its people get on its
 * projects: read-only, approve before publish, or edit.
 *
 * @extends Mutation<CreateClientArgs>
 */
#[ReactiveMutation('clients.create', result: ClientData::class)]
final class CreateClient extends Mutation
{
    public static function args(): string
    {
        return CreateClientArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', Client::class);
    }

    public function handle(Data $args): ClientData
    {
        $client = Client::query()->create(['name' => $args->name, 'rights' => $args->rights]);

        return ClientData::fromModel($client->loadCount('projects')->load(['memberships.user', 'openInvites']));
    }
}
