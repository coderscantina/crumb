<?php

declare(strict_types=1);

/**
 * Data for tests/e2e/shell.ts, on top of the dev seed: clients with and
 * without projects, long names that have to truncate, and a second team for
 * the owner. Run with `php artisan tinker --execute="require '<this file>';"`.
 */

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\LocaleSources;

$team = Team::query()->where('name', 'Dev team')->firstOrFail();
$team->update(['name' => 'Studio Nordlicht']);
$locales = app(LocaleSources::class)->locales();

app(CurrentTeam::class)->run($team, function () use ($locales) {
    $data = [
        'Demo client' => [['Demo shop', ['shop.demo-client.example']], ['Demo magazine', ['magazin.demo-client.example']]],
        'Bäckerei Sonnleitner' => [['Onlineshop', ['shop.sonnleitner.example', 'www.sonnleitner.example']], ['Filialfinder', ['filialen.sonnleitner.example']]],
        'Alpenrad Verleih' => [['Buchungsportal', ['buchen.alpenrad.example']]],
        'Kanzlei Brandstetter & Partner Rechtsanwälte' => [['Kanzlei-Website mit Mandantenportal', ['www.brandstetter-partner-rechtsanwaelte.example']]],
        'Hafenkino' => [],
    ];
    foreach ($data as $clientName => $projects) {
        $client = Client::query()->firstOrCreate(['name' => $clientName], ['rights' => ClientRights::Edit]);
        foreach ($projects as [$name, $domains]) {
            Project::query()->firstOrCreate(['client_id' => $client->id, 'name' => $name], [
                'domains' => $domains, 'default_locale' => 'de', 'locales' => $locales,
            ]);
        }
    }
});

// A second team for the owner, so the selector has something to switch to.
$other = Team::query()->firstOrCreate(['name' => 'Werkstatt Süd']);
$owner = User::query()->where('email', 'owner@crumb.test')->firstOrFail();
Membership::query()->withoutTeamScope()->updateOrCreate(
    ['team_id' => $other->id, 'user_id' => $owner->id],
    ['role_id' => Role::byKey('admin')->id],
);
echo Project::query()->withoutTeamScope()->count()." projects\n";
