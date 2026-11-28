<?php

declare(strict_types=1);

namespace App\Actions\Hosted;

use App\Models\DpaAcceptance;
use App\Models\User;
use App\Support\Hosted;

/**
 * Records that a team accepted the current DPA version, with who and when.
 * Accepting a version twice keeps the first record.
 */
final class AcceptDpa
{
    public function execute(string $teamId, User $user): DpaAcceptance
    {
        return DpaAcceptance::query()->withoutTeamScope()->firstOrCreate(
            ['team_id' => $teamId, 'version' => Hosted::dpaVersion()],
            ['user_id' => $user->id, 'accepted_at' => now()],
        );
    }
}
