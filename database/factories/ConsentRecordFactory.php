<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ConsentRecord;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An opt-in visitor who accepted everything on version 1 of a new project,
 * unless a project is given.
 *
 * @extends Factory<ConsentRecord>
 */
class ConsentRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::ulid(),
            'project_id' => Project::factory(),
            'team_id' => fn (array $attributes): string => Project::query()->withoutTeamScope()->findOrFail($attributes['project_id'])->team_id,
            'consent_id' => (string) Str::uuid(),
            'config_version' => 1,
            'choices' => ['analytics' => true, 'functional' => true, 'marketing' => true],
            'mode' => 'opt-in',
            'region' => null,
            'gpc' => false,
            'tc_string' => null,
            'ac_string' => null,
            'ip' => '203.0.113.0',
            'browser' => 'Firefox',
            'test' => false,
            'created_at' => now(),
        ];
    }

    /**
     * @param  array<string, bool>  $choices
     */
    public function choosing(array $choices): self
    {
        return $this->state(['choices' => $choices]);
    }
}
