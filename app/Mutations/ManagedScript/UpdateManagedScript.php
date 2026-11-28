<?php

declare(strict_types=1);

namespace App\Mutations\ManagedScript;

use App\Data\ManagedScriptData;
use App\Data\UpdateManagedScriptArgs;
use App\Models\ManagedScript;
use App\Support\ScriptTemplates;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Changes the parameters of a managed script. The args carry the version
 * the form read; a row that moved since answers 409 with the current row.
 *
 * @extends Mutation<UpdateManagedScriptArgs>
 */
#[ReactiveMutation('managedScripts.update', result: ManagedScriptData::class)]
final class UpdateManagedScript extends Mutation
{
    public function __construct(private readonly ScriptTemplates $templates) {}

    public static function args(): string
    {
        return UpdateManagedScriptArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', ManagedScript::query()->findOrFail($args->id)->project);
    }

    public function handle(Data $args): ManagedScriptData
    {
        $script = $this->lockVersion(ManagedScript::query()->findOrFail($args->id), $args->version);
        $template = $this->templates->find($script->template) ?? throw ValidationException::withMessages(['template' => __('projects.scripts.template')]);
        $this->templates->check($template, $args->parameters);

        $script->fill(['parameters' => $args->parameters])->save();

        return ManagedScriptData::fromModel($script);
    }
}
