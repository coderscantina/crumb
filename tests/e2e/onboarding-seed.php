<?php

declare(strict_types=1);

/**
 * Data for tests/e2e/onboarding.ts. Without ONBOARDING_CLIENT it empties the
 * dev seed's team: the client goes, its person stays as an account without
 * a membership. With ONBOARDING_CLIENT=<name> it makes that account one of
 * the named client's people, as an accepted invitation would. Run with
 * `php artisan tinker --execute="require '<this file>';"`.
 */

use App\Models\Client;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;

$team = Team::query()->where('name', 'Dev team')->firstOrFail();
$person = User::query()->where('email', 'client@crumb.test')->firstOrFail();
$name = getenv('ONBOARDING_CLIENT');

if ($name === false || $name === '') {
    Membership::query()->withoutTeamScope()->where('team_id', $team->id)->whereNotNull('client_id')->delete();
    Client::query()->withoutTeamScope()->where('team_id', $team->id)->delete();
} else {
    Membership::query()->withoutTeamScope()->create([
        'team_id' => $team->id,
        'user_id' => $person->id,
        'role_id' => Role::byKey(Role::CLIENT)->id,
        'client_id' => Client::query()->withoutTeamScope()->where('team_id', $team->id)->where('name', $name)->firstOrFail()->id,
    ]);
    $person->current_team_id = $team->id;
    $person->save();
}

app(AuthorizationService::class)->invalidateUser($person);
