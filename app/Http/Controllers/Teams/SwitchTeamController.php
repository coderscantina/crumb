<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teams;

use App\Actions\Teams\SwitchTeam;
use App\Data\TeamData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\SwitchTeamRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/teams/switch: open the app in another of the person's teams.
 * Membership is the whole rule, so there is no policy: a team the person is
 * not in does not exist for them, and answers 404 like any other team's row.
 */
final class SwitchTeamController extends Controller
{
    public function __invoke(SwitchTeamRequest $request, SwitchTeam $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $team = Team::query()
            ->whereIn('id', $user->memberships()->select('team_id'))
            ->findOrFail($request->string('teamId')->toString());

        // 200, not the 201 a Data response gives a POST: nothing is created.
        return response()->json(TeamData::fromModel($action->execute($user, $team)));
    }
}
