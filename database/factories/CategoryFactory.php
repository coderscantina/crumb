<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A custom category. The fixed four come with every project.
 *
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::ulid(),
            'project_id' => Project::factory(),
            'team_id' => fn (array $attributes): string => (string) Project::query()->withoutTeamScope()->findOrFail($attributes['project_id'])->team_id,
            'key' => 'custom-'.Str::lower(Str::random(6)),
            'name' => 'Custom',
            'description' => 'A custom category.',
            'preselected' => false,
            'position' => 10,
        ];
    }
}
