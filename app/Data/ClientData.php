<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Invite;
use App\Models\Membership;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A client on the clients page: its rights, how many projects it has, who
 * of its people can sign in and who was invited and has not answered. Load
 * `projects_count`, `memberships.user` and `openInvites` before mapping a
 * list.
 */
#[TypeScript]
final class ClientData extends Data
{
    /**
     * @param  array<int, ClientPersonData>  $people
     * @param  array<int, ClientInviteData>  $invites
     */
    public function __construct(
        public string $id,
        public string $name,
        public ClientRights $rights,
        public int $version,
        public int $projects,
        #[DataCollectionOf(ClientPersonData::class)]
        public array $people,
        #[DataCollectionOf(ClientInviteData::class)]
        public array $invites,
    ) {}

    public static function fromModel(Client $client): self
    {
        return new self(
            id: $client->id,
            name: $client->name,
            rights: $client->rights,
            version: $client->currentVersion(),
            // A 409 maps the bare row, without the count loaded.
            projects: array_key_exists('projects_count', $client->getAttributes()) ? (int) $client->getAttribute('projects_count') : $client->projects()->count(),
            people: $client->memberships
                ->map(fn (Membership $membership): ClientPersonData => new ClientPersonData($membership->user->id, $membership->user->name, $membership->user->email))
                ->sortBy('name')
                ->values()
                ->all(),
            invites: $client->openInvites
                ->map(fn (Invite $invite): ClientInviteData => new ClientInviteData($invite->id, $invite->email, $invite->expires_at->toIso8601String(), $invite->expires_at->isPast()))
                ->sortBy('email')
                ->values()
                ->all(),
        );
    }
}
