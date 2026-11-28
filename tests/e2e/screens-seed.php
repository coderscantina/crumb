<?php

declare(strict_types=1);

/**
 * Data for tests/e2e/screens.ts, on top of the dev seed and the demo data: an
 * invitation one of a client's people has not answered, so the client panel
 * and the users list show one. Run with
 * `php artisan tinker --execute="require '<this file>';"`.
 */

use App\Models\Client;
use App\Models\Invite;
use App\Models\Role;

$client = Client::query()->withoutTeamScope()->where('name', 'Nordlicht Outdoor')->firstOrFail();

$invite = new Invite([
    'team_id' => $client->team_id,
    'email' => 'marketing@nordlicht-outdoor.example',
    'role_id' => Role::byKey(Role::CLIENT)->id,
    'client_id' => $client->id,
    'token_hash' => Invite::hashToken('screens'),
    'expires_at' => now()->addDays(6),
]);
$invite->save();

echo $client->id;
