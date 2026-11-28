<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Membership;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A client on the clients page: its rights, how many projects it has and
 * who of its people can sign in. Load `projects_count` and
 * `memberships.user` before mapping a list.
 */
#[TypeScript]
final class ClientData extends Data
{
    /**
     * @param  array<int, ClientPersonData>  $people
     */
    public function __construct(
        public string $id,
        public string $name,
        public ClientRights $rights,
        public int $version,
        public int $projects,
        #[DataCollectionOf(ClientPersonData::class)]
        public array $people,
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
        );
    }
}
