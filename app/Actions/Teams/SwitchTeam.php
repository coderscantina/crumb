<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;

/**
 * Makes a team the one the app opens in. The caller has checked the
 * membership. Live subscriptions are dropped, because every one of them was
 * authorized and computed for the team the person is leaving.
 */
final class SwitchTeam
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly CurrentTeam $currentTeam,
    ) {}

    public function execute(User $user, Team $team): Team
    {
        $user->current_team_id = $team->id;
        $user->save();
        $user->unsetRelation('role');

        $this->currentTeam->forget();
        $this->authorization->invalidateUser($user);

        return $team;
    }
}
