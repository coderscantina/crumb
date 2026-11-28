<?php

declare(strict_types=1);

namespace App\Mutations\Client;

use App\Data\IdArgs;
use App\Models\Client;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Removes a client that has no projects left, and its people's access to
 * the team with it. Their accounts stay.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('clients.delete')]
final class DeleteClient extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('delete', Client::query()->findOrFail($args->id));
    }

    public function handle(Data $args): null
    {
        $client = $this->lock(Client::query()->findOrFail($args->id));

        if ($client->projects()->exists()) {
            throw ValidationException::withMessages(['id' => __('projects.clients.hasProjects')]);
        }

        // One by one, so each removal reaches invalidation and the audit trail.
        $client->memberships->each->delete();
        $client->delete();

        return null;
    }
}
