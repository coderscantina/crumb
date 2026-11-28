<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ManagedScript;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A managed Google Analytics 4 tag on a new service, unless a service is given.
 *
 * @extends Factory<ManagedScript>
 */
class ManagedScriptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::ulid(),
            'service_id' => Service::factory(),
            'project_id' => fn (array $attributes): string => $this->service($attributes)->project_id,
            'team_id' => fn (array $attributes): string => $this->service($attributes)->team_id,
            'template' => 'google-analytics',
            'parameters' => ['measurementId' => 'G-TEST123456'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function service(array $attributes): Service
    {
        return Service::query()->withoutTeamScope()->findOrFail($attributes['service_id']);
    }
}
