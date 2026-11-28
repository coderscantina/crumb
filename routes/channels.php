<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Presence;
use Illuminate\Support\Facades\Broadcast;

// Reactive subscription channels are registered by the reactive package.
// Feature channels go here; private only when they carry resource data.

// The roster of a screen in a team. The resource segment names the ability
// that opens it (App\Support\Presence), checked in that team, so a new roster
// needs no registration here and two teams never share one. Returning null
// rather than false: both reject, and null reads as "no member payload",
// which is what a presence callback is being asked for.
Broadcast::channel('presence.{team}.{resource}', fn (User $user, string $team, string $resource): ?array => Presence::join($user, $team, $resource));
