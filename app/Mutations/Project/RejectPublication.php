<?php

declare(strict_types=1);

namespace App\Mutations\Project;

use App\Actions\Publishing\Publish;
use App\Data\PublicationData;
use App\Data\RejectPublicationArgs;
use App\Models\Publication;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Declines a publish waiting for the client. Nothing is written; the live
 * version stays as it was. An optional reason goes to the history and to the
 * person who asked.
 *
 * @extends Mutation<RejectPublicationArgs>
 */
#[ReactiveMutation('projects.reject', result: PublicationData::class)]
final class RejectPublication extends Mutation
{
    public function __construct(private readonly Publish $publish) {}

    public static function args(): string
    {
        return RejectPublicationArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('approve', Publication::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): PublicationData
    {
        $publication = $this->lock(Publication::query()->findOrFail($args->id));
        $user = Auth::user();
        assert($user instanceof User);

        return PublicationData::fromModel($this->publish->reject($publication, $user, $args->reason)->load(['requester', 'decider']));
    }
}
