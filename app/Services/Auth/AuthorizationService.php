<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Contracts\Registry;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Answers "can this user do X in this team". A person's abilities are those
 * of their role in the team asked about; outside a team they have none.
 * `is_root` holds every ability in every team.
 *
 * The ability strings carry no scope (`users.view`, not `team.users.view`):
 * the team is the scope argument, and left out it is the current team. The
 * abilities of every team a person is in are cached as one entry for an
 * hour, so one forget busts them all on any membership or role change.
 */
class AuthorizationService
{
    /**
     * Impure: the answer follows memberships and roles as they change.
     *
     * @phpstan-impure
     */
    public function can(User $user, string $ability, Team|string|null $team = null): bool
    {
        return $this->tokenAllows($user, $ability)
            && ($user->is_root || in_array($ability, $this->abilitiesFor($user, $team), true));
    }

    /**
     * @return array<int, string>
     */
    public function abilitiesFor(User $user, Team|string|null $team = null): array
    {
        if ($user->is_root) {
            /** @var array<int, string> $all */
            $all = config('abilities.abilities', []);

            return $all;
        }

        $teamId = $team instanceof Team ? $team->id : ($team ?? app(CurrentTeam::class)->id());

        if ($teamId === null) {
            return [];
        }

        /** @var array<string, array<int, string>> $byTeam */
        $byTeam = Cache::remember(
            $this->cacheKey($user->id),
            now()->addSeconds((int) config('abilities.cache_ttl_seconds', 3600)),
            fn () => $this->load($user->id),
        );

        return $byTeam[$teamId] ?? [];
    }

    /**
     * Busting the ability cache is also the moment a live subscription may
     * have become one the user is no longer allowed to see. A recompute
     * re-authorizes, but only when the result changes, so the subscriptions
     * are dropped here instead of waiting for a write that may never come.
     */
    public function invalidateUser(User|string $user): void
    {
        $id = $user instanceof User ? $user->id : $user;

        Cache::forget($this->cacheKey($id));
        app(Registry::class)->purgeUser($id);
    }

    public function invalidateRole(Role $role): void
    {
        DB::table('memberships')
            ->where('role_id', $role->id)
            ->distinct()
            ->pluck('user_id')
            ->each(fn (string $id) => $this->invalidateUser($id));
    }

    /**
     * A request authenticated by a personal access token may do what the
     * token was granted and what its owner may do today, whichever is less.
     * Root is no exception: a root user's token carries the abilities it was
     * minted with, not all of them. A session carries no token and passes.
     */
    private function tokenAllows(User $user, string $ability): bool
    {
        $token = $user->currentAccessToken();

        return ! $token instanceof PersonalAccessToken || $token->can($ability);
    }

    /**
     * @return array<string, array<int, string>> team id => abilities
     */
    private function load(string $userId): array
    {
        $rows = DB::table('memberships')
            ->join('roles', 'roles.id', '=', 'memberships.role_id')
            ->where('memberships.user_id', $userId)
            ->pluck('roles.abilities', 'memberships.team_id');

        $abilities = [];

        foreach ($rows as $teamId => $json) {
            /** @var array<int, string> $decoded */
            $decoded = is_string($json) ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : [];
            $abilities[(string) $teamId] = $decoded;
        }

        return $abilities;
    }

    private function cacheKey(string $userId): string
    {
        return "authz:user:{$userId}:v2";
    }
}
