<?php

declare(strict_types=1);

/**
 * Data for tests/e2e/screens.ts, on top of the dev seed and the demo data: an
 * invitation one of a client's people has not answered, so the client panel
 * and the users list show one, and an unseen notification with long names for
 * the owner, so the inbox has a row and both of its actions. Run with
 * `php artisan tinker --execute="require '<this file>';"`.
 */

use App\Models\Client;
use App\Models\Invite;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;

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

Notification::factory()->create([
    'notifiable_id' => User::query()->where('email', 'owner@crumb.test')->firstOrFail()->id,
    'type' => 'publishing.approved',
    'data' => ['project' => 'Nordlicht Outdoor online shop and magazine', 'version' => 12, 'name' => 'Alexandra Brandstetter'],
]);

echo $client->id;
