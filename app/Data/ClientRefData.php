<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ClientRights;
use App\Models\Client;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The client a signed-in client's person belongs to, and its rights. */
#[TypeScript]
final class ClientRefData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ClientRights $rights,
    ) {}

    public static function fromModel(Client $client): self
    {
        return new self($client->id, $client->name, $client->rights);
    }
}
