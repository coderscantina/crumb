<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Publishing\Publish;
use App\Data\PublicationData;
use App\Data\PublishProjectArgs;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Publishes a project as it is now: a new config version, and a new scope
 * version only if a category or service was added or a service moved, or if
 * the caller gives a reason to ask every visitor again. For a
 * client that approves before publish, the result is `pending` until one of
 * the client's people approves it.
 *
 * @extends Mutation<PublishProjectArgs>
 */
#[ReactiveMutation('projects.publish', result: PublicationData::class)]
final class PublishProject extends Mutation
{
    public function __construct(private readonly Publish $publish) {}

    public static function args(): string
    {
        return PublishProjectArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('publish', Project::query()->findOrFail($args->id));
    }

    public function handle(Data $args): PublicationData
    {
        $project = $this->lock(Project::query()->findOrFail($args->id));
        $user = Auth::user();
        assert($user instanceof User);

        return PublicationData::fromModel($this->publish->request($project, $user, $args->askAgainReason)->load(['requester', 'decider']));
    }
}
