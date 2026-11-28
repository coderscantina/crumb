<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An analytics service on a new project, unless a project is given.
 *
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::ulid(),
            'project_id' => Project::factory(),
            'team_id' => fn (array $attributes): string => $this->project($attributes)->team_id,
            'category_id' => fn (array $attributes): string => $this->project($attributes)->categories()->withoutTeamScope()->where('key', 'analytics')->value('id'),
            'key' => 'svc-'.Str::lower(Str::random(6)),
            'name' => 'Some analytics',
            'vendor' => 'Vendor Ltd.',
            'description' => 'Counts visits.',
            'privacy_policy_url' => 'https://vendor.example/privacy',
            'hosts' => ['tags.vendor.example'],
            'cookies' => [['name' => '_v', 'retentionDays' => 365]],
            'storage' => [],
            'consent_mode' => [],
        ];
    }

    /** Puts the service in another category of its project. */
    public function in(string $categoryKey): self
    {
        return $this->state(['category_id' => fn (array $attributes): string => $this->project($attributes)->categories()->withoutTeamScope()->where('key', $categoryKey)->value('id')]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function project(array $attributes): Project
    {
        return Project::query()->withoutTeamScope()->findOrFail($attributes['project_id']);
    }
}
