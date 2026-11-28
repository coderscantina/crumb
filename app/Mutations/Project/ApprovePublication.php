<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Publishing\Publish;
use App\Data\IdArgs;
use App\Data\PublicationData;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Approves a publish waiting for the client and writes its files exactly as
 * they were compiled when the agency asked. Only the client's own people
 * approve, and only for a client with the `approve` right.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('projects.approve', result: PublicationData::class)]
final class ApprovePublication extends Mutation
{
    public function __construct(private readonly Publish $publish) {}

    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('approve', Publication::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): PublicationData
    {
        $publication = $this->lock(Publication::query()->findOrFail($args->id));
        $this->lock($publication->project);
        $user = Auth::user();
        assert($user instanceof User);

        return PublicationData::fromModel($this->publish->approve($publication, $user)->load(['requester', 'decider']));
    }
}
