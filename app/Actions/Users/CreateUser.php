<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\Membership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\Hosted;
use App\Support\InstallState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Creates an account. The very first account gets a team of its own and
 * becomes its owner (except on hosted crumb, where a signup makes every
 * team); every later account joins a team through an invite.
 */
class CreateUser
{
    public function __construct(
        private readonly InstallState $state,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, locale?: string, email_verified_at?: Carbon|null}  $attributes
     */
    public function execute(array $attributes): User
    {
        $user = DB::transaction(function () use ($attributes) {
            // Serialise first-account detection: two concurrent registrations
            // on a fresh install must not both become owner.
            $isFirst = ! User::query()->lockForUpdate()->exists();

            $user = new User;
            $user->fill([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'password' => $attributes['password'],
                'locale' => $attributes['locale'] ?? app()->getLocale(),
            ]);
            $user->email_verified_at = $attributes['email_verified_at'] ?? null;
            $user->save();

            // On hosted crumb every team comes from a signup (CompleteSignup).
            if ($isFirst && ! Hosted::enabled()) {
                $team = Team::query()->create(['name' => __('teams.first', ['name' => $user->name])]);
                $this->join($user, $team, Role::byKey(Role::OWNER));
            }

            return $user;
        });

        $this->state->closeRegistration();

        return $user;
    }

    /**
     * Adds the account to a team with a role and opens the app in it. With a
     * client, the account joins as one of that client's people.
     */
    public function join(User $user, Team $team, Role $role, ?string $clientId = null): Membership
    {
        $membership = Membership::query()->withoutTeamScope()->firstOrCreate(
            ['team_id' => $team->id, 'user_id' => $user->id],
            ['role_id' => $role->id, 'client_id' => $clientId],
        );

        $user->current_team_id = $team->id;
        $user->save();
        app(CurrentTeam::class)->forget();

        return $membership;
    }
}
