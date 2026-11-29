<?php

declare(strict_types=1);

/**
 * Data for tests/e2e/project.ts, on top of the dev seed and the demo data
 * (DemoSeeder): the project "Nordlicht Shop" gets services, managed
 * scripts, text overrides, a look that is not live yet, and findings for
 * its latest scan, so every section of a project has something to show.
 * The fixture Global Vendor List is stored too, for the TCF section, with
 * three of Google's ad tech providers from tests/Fixtures/tcf.
 * Run with `php artisan tinker --execute="require '<this file>';"`.
 */

use App\Actions\Projects\AddCatalogService;
use App\Enums\FindingType;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Project;
use App\Models\Scan;
use App\Models\TcfList;
use App\Models\TcfVendorList;
use App\Models\Team;
use App\Support\CurrentTeam;

$team = Team::query()->where('name', 'Dev team')->firstOrFail();

app(CurrentTeam::class)->run($team, function (): void {
    $project = Project::query()->where('name', 'Nordlicht Shop')->firstOrFail();
    $domain = $project->domains[0];
    $add = app(AddCatalogService::class);

    foreach (['google-analytics' => ['measurementId' => 'G-NORD123456'], 'meta-pixel' => ['pixelId' => '1234567890123456']] as $template => $parameters) {
        $project->managedScripts()->create(['service_id' => $add->execute($project, $template)->id, 'template' => $template, 'parameters' => $parameters]);
    }
    $add->execute($project, 'youtube');
    $add->execute($project, 'stripe');
    $project->services()->create([
        'category_id' => $project->categories()->where('key', 'functional')->value('id'),
        'key' => 'store-finder',
        'name' => 'Filialfinder',
        'vendor' => 'Nordlicht Outdoor GmbH',
        'description' => 'Merkt sich die zuletzt gewählte Filiale.',
        'privacy_policy_url' => "https://{$domain}/datenschutz",
        'hosts' => [],
        'cookies' => [['name' => 'nl_store', 'retentionDays' => 90]],
        'storage' => [],
        'consent_mode' => [],
    ]);

    $project->update([
        'texts' => [
            'de' => ['banner.title' => 'Cookies bei Nordlicht', 'banner.acceptAll' => 'Alle erlauben'],
            'en' => ['banner.title' => 'Cookies at Nordlicht'],
        ],
        'theme' => [...$project->theme, 'tokens' => ['primary' => '#0f6b5c', 'dark' => ['primary' => '#63c7b2']]],
    ]);

    $pages = ["https://{$domain}/", "https://{$domain}/zelte", "https://{$domain}/kontakt"];
    $earlier = Scan::query()->create([
        'project_id' => $project->id,
        'driver' => ScanDriver::configured(),
        'trigger' => Scan::SCHEDULE,
        'status' => ScanStatus::Done,
        'pages' => $pages,
        'claimed_at' => now()->subDays(9),
        'finished_at' => now()->subDays(9),
        'violations' => 0,
    ]);
    $earlier->created_at = now()->subDays(9);
    $earlier->save();

    // The demo data's scan with violations has no findings: replace it by one that has them, newest.
    Scan::query()->where('project_id', $project->id)->where('violations', '>', 0)->delete();
    $scan = Scan::query()->create([
        'project_id' => $project->id,
        'driver' => ScanDriver::configured(),
        'trigger' => Scan::SCHEDULE,
        'status' => ScanStatus::Done,
        'pages' => $pages,
        'claimed_at' => now()->subDays(2),
        'finished_at' => now()->subDays(2),
        'violations' => 2,
    ]);
    $scan->created_at = now()->subDays(2);
    $scan->save();

    $finding = fn (FindingType $type, string $name, ?string $scope, bool $before, array $rest = []): array => [
        'type' => $type,
        'name' => $name,
        'scope' => $scope,
        'before_consent' => $before,
        'after_consent' => true,
        'pages' => $before ? $pages : [$pages[0]],
        'details' => $type === FindingType::Cookie ? ['lifetime' => 7776000, 'initiators' => []] : [],
        ...$rest,
    ];

    $scan->findings()->createMany([
        // A service the project has, whose tag the site still loads itself, unmarked.
        $finding(FindingType::Cookie, '_fbp', ".{$domain}", true),
        // In the catalogue, not in the project: one click adds it.
        $finding(FindingType::Request, 'static.hotjar.com', null, true, ['details' => ['initiators' => ["https://{$domain}/assets/app.js"]]]),
        $finding(FindingType::Cookie, '_hjSessionUser_3141592', ".{$domain}", false, ['ocd' => [
            'category' => 'analytics', 'platform' => 'Hotjar', 'vendor' => 'Hotjar Ltd', 'retention' => '1 year', 'privacyPolicyUrl' => 'https://www.hotjar.com/legal/policies/privacy/',
            'description' => 'Set when a user first lands on a page. Persists the Hotjar User ID which is unique to that site.',
        ]]),
        // Known to the Open Cookie Database only.
        $finding(FindingType::Cookie, 'intercom-id-ab12cd34', ".{$domain}", false, ['ocd' => [
            'category' => 'functional', 'platform' => 'Intercom', 'vendor' => 'Intercom', 'retention' => '9 months', 'privacyPolicyUrl' => 'https://www.intercom.com/legal/privacy',
            'description' => 'Anonymous visitor identifier cookie for the messenger.',
        ]]),
        // Known to nobody.
        $finding(FindingType::Storage, 'nl:recently-viewed', 'local', false),
        $finding(FindingType::Cookie, '_ga', ".{$domain}", false),
        $finding(FindingType::Cookie, '_ga_NORD123456', ".{$domain}", false),
        $finding(FindingType::Request, 'www.youtube-nocookie.com', null, false),
        $finding(FindingType::Cookie, 'nl_store', $domain, false),
    ]);
});

$list = json_decode((string) file_get_contents(base_path('packages/fixtures/tcf/vendor-list.json')), true, 512, JSON_THROW_ON_ERROR);
TcfVendorList::query()->firstOrCreate(['version' => $list['vendorListVersion']], [
    'policy_version' => $list['tcfPolicyVersion'],
    'last_updated' => $list['lastUpdated'],
    'document' => $list,
    'translations' => [],
]);
TcfList::store(TcfList::ATPS, now(), [
    20 => ['name' => 'Eacnur', 'privacyUrl' => 'https://eacnur.org/es/politica-privacidad'],
    43 => ['name' => 'AdPredictive', 'privacyUrl' => 'https://adpredictive.com/privacy'],
    70 => ['name' => 'Akamai', 'privacyUrl' => 'http://www.akamai.com/compliance/privacy'],
]);
