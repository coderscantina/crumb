<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Team;
use App\Support\CurrentTeam;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Found by name: Laravel resolves App\Models\Client to this class, so
 * neither side needs to name the other.
 *
 * Pins its own id and never defaults a relation to another factory: two
 * factories that default to each other recurse until the memory limit.
 *
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::ulid(),
            // The team the test acts in, or a team of its own.
            'team_id' => app(CurrentTeam::class)->id() ?? Team::factory(),
            'name' => fake()->company(),
            'rights' => ClientRights::ReadOnly,
        ];
    }

    public function rights(ClientRights $rights): self
    {
        return $this->state(['rights' => $rights]);
    }
}
