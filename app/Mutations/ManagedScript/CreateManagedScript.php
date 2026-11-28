<?php

declare(strict_types=1);

namespace App\Mutations\ManagedScript;

use App\Actions\Projects\AddCatalogService;
use App\Data\CreateManagedScriptArgs;
use App\Data\ManagedScriptData;
use App\Models\Project;
use App\Support\ScriptTemplates;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * Has crumb host a tag for a project: a script template with the project's
 * parameters, checked against the template's patterns. The template's
 * catalogue service is added to the project when it is not there yet, which
 * changes the consent scope on the next publish.
 *
 * @extends Mutation<CreateManagedScriptArgs>
 */
#[ReactiveMutation('managedScripts.create', result: ManagedScriptData::class)]
final class CreateManagedScript extends Mutation
{
    public function __construct(
        private readonly ScriptTemplates $templates,
        private readonly AddCatalogService $addService,
    ) {}

    public static function args(): string
    {
        return CreateManagedScriptArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Project::query()->findOrFail($args->projectId));
    }

    public function handle(Data $args): ManagedScriptData
    {
        $project = $this->lock(Project::query()->findOrFail($args->projectId));
        $template = $this->templates->find($args->template) ?? throw ValidationException::withMessages(['template' => __('projects.scripts.template')]);
        $this->templates->check($template, $args->parameters);

        $script = $project->managedScripts()->create([
            'service_id' => $this->addService->execute($project, $template['service'])->id,
            'template' => $template['key'],
            'parameters' => $args->parameters,
        ]);

        return ManagedScriptData::fromModel($script);
    }
}
