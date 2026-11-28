<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;

/**
 * A team's acceptance of one version of the data processing agreement on
 * hosted crumb: the proof Coder's Cantina keeps as the processor. Never
 * changed; a new DPA version is a new row.
 *
 * @property string $id
 * @property string $team_id
 * @property string|null $user_id
 * @property string $version
 * @property Carbon $accepted_at
 */
#[Fillable(['team_id', 'user_id', 'version', 'accepted_at'])]
class DpaAcceptance extends Model
{
    use BelongsToTeam;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }
}
