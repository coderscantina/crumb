<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A purpose group of a project. The four fixed keys take their texts from
 * the shipped locale sources; a custom category brings its own `name` and
 * `description`, used in every locale without an override.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property string $key
 * @property string|null $name
 * @property string|null $description
 * @property bool $preselected
 * @property int $position
 */
#[Fillable(['project_id', 'key', 'name', 'description', 'preselected', 'position'])]
class Category extends Model
{
    use BelongsToTeam;

    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    public const string NECESSARY = 'necessary';

    /** Every project has these, in this order. Necessary is never removed. */
    public const array FIXED = ['necessary', 'functional', 'analytics', 'marketing'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['preselected' => 'boolean', 'position' => 'integer'];
    }

    public function isFixed(): bool
    {
        return in_array($this->key, self::FIXED, true);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
