<?php

declare(strict_types=1);

namespace App\Mutations\TcfSuspension;

use App\Actions\Tcf\SuspendTcf;
use App\Data\CreateTcfSuspensionArgs;
use App\Data\TcfSuspensionData;
use App\Models\Project;
use App\Models\TcfSuspension;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * The operator suspends TCF for a project or a team of any team on the
 * install, and it goes off at once (SuspendTcf). Root only.
 *
 * @extends Mutation<CreateTcfSuspensionArgs>
 */
#[ReactiveMutation('tcfSuspensions.create', result: TcfSuspensionData::class)]
final class CreateTcfSuspension extends Mutation
{
    public function __construct(private readonly SuspendTcf $suspend) {}

    public static function args(): string
    {
        return CreateTcfSuspensionArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('create', TcfSuspension::class);
    }

    public function handle(Data $args): TcfSuspensionData
    {
        // The operator acts across teams.
        $project = $args->projectId !== null ? Project::query()->withoutTeamScope()->findOrFail($args->projectId) : null;
        $team = Team::query()->findOrFail($project->team_id ?? $args->teamId);
        $user = Auth::user();
        assert($user instanceof User);

        $this->suspend->suspend($team->id, $project, trim($args->reason), $user);

        return TcfSuspensionData::from(TcfSuspension::query()->with(['team', 'project', 'suspender'])->latest('id')->firstOrFail());
    }
}
