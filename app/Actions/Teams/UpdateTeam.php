<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;

/**
 * Does the work behind POST /api/teams/update: renames a team. The caller
 * has checked that the person may.
 */
final class UpdateTeam
{
    /**
     * @param  array<string, mixed>  $input  validated by UpdateTeamRequest
     */
    public function execute(Team $team, array $input): Team
    {
        $team->update(['name' => $input['name']]);

        return $team;
    }
}
