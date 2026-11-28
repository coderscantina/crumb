<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;

/**
 * The last install check of a project: per domain, whether its home page
 * loads the project's pointer file.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property array<int, array{domain: string, status: string}> $results status: found, missing or unreachable
 * @property Carbon $checked_at
 */
#[Fillable(['project_id', 'results', 'checked_at'])]
class InstallCheck extends Model
{
    use BelongsToTeam;

    public const string FOUND = 'found';

    public const string MISSING = 'missing';

    public const string UNREACHABLE = 'unreachable';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['results' => 'array', 'checked_at' => 'datetime'];
    }
}
