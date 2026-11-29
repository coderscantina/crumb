<?php

declare(strict_types=1);

namespace App\Mutations\TcfSuspension;

use App\Actions\Tcf\SuspendTcf;
use App\Data\LiftTcfSuspensionArgs;
use App\Data\TcfSuspensionData;
use App\Models\TcfSuspension;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * The operator lifts a TCF suspension. Nothing is published: the next
 * publish of each project brings TCF back. Root only.
 *
 * @extends Mutation<LiftTcfSuspensionArgs>
 */
#[ReactiveMutation('tcfSuspensions.lift', result: TcfSuspensionData::class)]
final class LiftTcfSuspension extends Mutation
{
    public function __construct(private readonly SuspendTcf $suspend) {}

    public static function args(): string
    {
        return LiftTcfSuspensionArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', TcfSuspension::class);
    }

    public function handle(Data $args): TcfSuspensionData
    {
        $suspension = $this->lock(TcfSuspension::query()->findOrFail($args->id));
        if ($suspension->lifted_at !== null) {
            throw ValidationException::withMessages(['id' => __('projects.tcf.lifted')]);
        }

        $user = Auth::user();
        assert($user instanceof User);
        $this->suspend->lift($suspension, $user);

        return TcfSuspensionData::from($suspension->load(['team', 'project', 'suspender']));
    }
}
