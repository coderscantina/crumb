<?php

declare(strict_types=1);

namespace App\Queries\Client;

use App\Data\ClientData;
use App\Models\Client;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Kit\Reactive\Attributes\ReactiveQuery;
use Kit\Reactive\NoArgs;
use Kit\Reactive\Query;
use Spatie\LaravelData\Data;

/**
 * The agency's clients by name, with their rights, project count, the
 * people who can sign in for them and the invitations still open.
 *
 * @extends Query<NoArgs>
 */
#[ReactiveQuery('clients.list', result: ClientData::class, list: true)]
final class ListClients extends Query
{
    public static function args(): string
    {
        return NoArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('viewAny', Client::class);
    }

    /**
     * @return Collection<int, ClientData>
     */
    public function handle(Data $args): mixed
    {
        return ClientData::collect(
            Client::query()->withCount('projects')->with(['memberships.user', 'openInvites'])->orderBy('name')->orderBy('id')->get(),
        );
    }
}
