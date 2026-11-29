<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant: an agency, with its people and everything they work on. Every
 * model below a team carries `team_id` and uses BelongsToTeam (decision
 * 0003).
 *
 * @property string $id
 * @property string $name
 * @property string|null $template_project_id the project new projects start from
 */
#[Fillable(['name', 'template_project_id'])]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /**
     * Who is in the team and with which role. Read across the team scope,
     * because a team's own membership list is what decides who may see it.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutTeamScope();
    }
}
