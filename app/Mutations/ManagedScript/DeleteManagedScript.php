<?php

declare(strict_types=1);

namespace App\Mutations\ManagedScript;

use App\Data\IdArgs;
use App\Models\ManagedScript;
use Illuminate\Contracts\Auth\Authenticatable;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Stops hosting a tag. Its service stays in the project: visitors agreed to
 * it, and the site may still load the tag from its own markup.
 *
 * @extends Mutation<IdArgs>
 */
#[ReactiveMutation('managedScripts.delete')]
final class DeleteManagedScript extends Mutation
{
    public static function args(): string
    {
        return IdArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', ManagedScript::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): null
    {
        $this->lock(ManagedScript::query()->findOrFail($args->id))->delete();

        return null;
    }
}
