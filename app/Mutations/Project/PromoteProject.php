<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Projects\PromoteEnvironment;
use App\Data\IdArgs;
use App\Data\PublicationData;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Promotes a test environment to production (PromoteEnvironment): its banner
 * goes into production, which publishes at once or waits for the client's
 * approval like any publish. Needs the right to publish production. The
 * test environment stays.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('projects.promote', result: PublicationData::class)]
final class PromoteProject extends Mutation
{
    public function __construct(private readonly PromoteEnvironment $promote) {}

    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $environment = Project::query()->findOrFail($args->id);
        $this->gate($user)->authorize('view', $environment);

        if (! $environment->isTest()) {
            throw new AuthorizationException;
        }

        $this->gate($user)->authorize('publish', Project::query()->findOrFail($environment->parent_id));
    }

    public function handle(Data $args): PublicationData
    {
        $environment = $this->lock(Project::query()->findOrFail($args->id));
        $production = $this->lock(Project::query()->findOrFail($environment->parent_id));
        $user = Auth::user();
        assert($user instanceof User);

        return PublicationData::fromModel($this->promote->execute($environment, $production, $user)->load(['requester', 'decider']));
    }
}
