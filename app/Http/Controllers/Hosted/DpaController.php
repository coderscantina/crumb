<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hosted;

use App\Actions\Hosted\AcceptDpa;
use App\Data\DpaData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hosted\AcceptDpaRequest;
use App\Models\DpaAcceptance;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use App\Support\Hosted;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The clickwrap DPA step for the signed-in person's current team. Outside
 * `app.access`, which refuses a hosted team without an accepted DPA. Only a
 * holder of `dpa.accept` (owners) accepts on the team's behalf.
 */
final class DpaController extends Controller
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    public function show(Request $request): DpaData
    {
        [$user, $team] = $this->context($request);
        $acceptance = DpaAcceptance::query()->withoutTeamScope()
            ->where('team_id', $team->id)
            ->where('version', Hosted::dpaVersion())
            ->first();

        return new DpaData(
            version: Hosted::dpaVersion(),
            text: Hosted::dpaText(),
            team: $team->name,
            accepted: $acceptance !== null,
            acceptedAt: $acceptance?->accepted_at->toIso8601String(),
            canAccept: $this->authorization->can($user, 'dpa.accept', $team),
        );
    }

    public function accept(AcceptDpaRequest $request, AcceptDpa $accept): Response
    {
        [$user, $team] = $this->context($request);
        abort_unless($this->authorization->can($user, 'dpa.accept', $team), 403);

        $accept->execute($team->id, $user);

        return response()->noContent();
    }

    /**
     * @return array{User, Team}
     */
    private function context(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $team = app(CurrentTeam::class)->team();
        abort_unless($team instanceof Team, 404);

        return [$user, $team];
    }
}
