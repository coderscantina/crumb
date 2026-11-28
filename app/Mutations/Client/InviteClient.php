<?php

declare(strict_types=1);

namespace App\Mutations\Client;

use App\Actions\Invites\CreateInvite;
use App\Data\InviteClientArgs;
use App\Data\InviteData;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Invites a person as one of the client's people: they join the team with
 * the client role and see this client's projects only.
 *
 * @extends Mutation<InviteClientArgs>
 */
#[ReactiveMutation('clients.invite', result: InviteData::class)]
final class InviteClient extends Mutation
{
    public function __construct(private readonly CreateInvite $createInvite) {}

    public static function args(): string
    {
        return InviteClientArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Client::query()->findOrFail($args->clientId));
    }

    public function handle(Data $args): InviteData
    {
        $client = Client::query()->findOrFail($args->clientId);
        $actor = Auth::user();
        assert($actor instanceof User);

        $invite = $this->createInvite->execute($args->email, Role::byKey(Role::CLIENT), $actor, $client);

        return InviteData::fromModel($invite->load(['role', 'inviter']));
    }
}
