<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Data\IdArgs;
use App\Models\Project;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Deletes a project with its categories, services and history. Its
 * published files stay where they are: a site still embedding them keeps a
 * working banner until the agency removes the tag. Its consent records stay
 * until the team's retention runs out (decision 0016). Deleting production
 * deletes its test environments; deleting a test environment needs only the
 * right to edit it (0026).
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('projects.delete')]
final class DeleteProject extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('delete', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): null
    {
        $project = $this->lock(Project::query()->findOrFail($args->id));

        $project->environments->each(self::remove(...));
        self::remove($project);

        return null;
    }

    private static function remove(Project $project): void
    {
        // Services first: they hold the categories with a restricting key.
        $project->services->each->delete();
        $project->delete();
    }
}
