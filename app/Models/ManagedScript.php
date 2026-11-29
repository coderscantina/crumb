<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ManagedScriptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Kit\Reactive\Concurrency\Versioned;

/**
 * A tag crumb hosts for a project: a script template (resources/catalog/scripts)
 * with the project's parameters. Publishing renders it into the config's
 * `scripts`, and the runtime adds it to the site once its service is allowed,
 * so the site carries nothing but the crumb snippet.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property string $service_id
 * @property string $template key of a script template
 * @property array<string, string> $parameters template parameter key => value
 * @property int $version
 */
#[Fillable(['project_id', 'service_id', 'template', 'parameters'])]
class ManagedScript extends Model
{
    use Auditable;
    use BelongsToTeam;

    /** @use HasFactory<ManagedScriptFactory> */
    use HasFactory;

    use Versioned;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['parameters' => 'array'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
