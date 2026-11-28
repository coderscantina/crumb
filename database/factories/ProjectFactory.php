<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Client;
use App\Models\Project;
use App\Models\Team;
use App\Support\CurrentTeam;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A project with a client of its own in the same team. Creating one also
 * creates the four fixed categories (Project::booted()).
 *
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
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
            'client_id' => fn (array $attributes): string => Client::factory()->create(['team_id' => $attributes['team_id']])->id,
            'name' => fake()->domainWord(),
            'domains' => [fake()->domainName()],
            'default_locale' => 'en',
            'locales' => ['de', 'en'],
            'privacy_policy_url' => 'https://example.com/privacy',
        ];
    }
}
