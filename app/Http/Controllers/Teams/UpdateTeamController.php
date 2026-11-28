<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teams;

use App\Actions\Teams\UpdateTeam;
use App\Data\TeamData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\UpdateTeamRequest;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/teams/update: rename the team the app is open in. The payload
 * names no team, so no other team can be reached through it, and only a
 * role with `teams.manage` there may do it.
 */
final class UpdateTeamController extends Controller
{
    public function __invoke(
        UpdateTeamRequest $request,
        UpdateTeam $action,
        CurrentTeam $current,
        AuthorizationService $authorization,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $team = $current->team();

        abort_if($team === null, 404);
        abort_unless($authorization->can($user, 'teams.manage', $team), 403);

        // 200, not the 201 a Data response gives a POST: nothing is created.
        return response()->json(TeamData::fromModel($action->execute($team, $request->validated())));
    }
}
