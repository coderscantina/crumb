<?php

/**
 * The app side of tests/e2e/scan.ts, run in the e2e's environment:
 *
 *   php scan-helper.php <root> setup '<deployments JSON>'   projects for the fixture deployments, an installation
 *   php scan-helper.php <root> queue [<host>]                queue a scan of every project, or of one
 *   php scan-helper.php <root> results <driver>              the latest result of each project for a driver
 */

declare(strict_types=1);

use App\Actions\Scanning\FindingMatcher;
use App\Actions\Scanning\QueueScan;
use App\Enums\ScanStatus;
use App\Models\Category;
use App\Models\Client;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScannerInstallation;
use App\Models\ScanSettings;
use App\Models\Service;
use App\Models\Team;
use App\Support\CurrentTeam;
use Database\Seeders\DevSeeder;
use Illuminate\Contracts\Console\Kernel;

/** @var array<int, string> $arguments */
$arguments = $_SERVER['argv'];
[, $root, $command, $input] = $arguments + [null, '', '', ''];
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$team = Team::query()->where('name', DevSeeder::TEAM)->firstOrFail();

echo app(CurrentTeam::class)->run($team, fn (): string => match ($command) {
    'setup' => setup($team, json_decode($input, true, flags: JSON_THROW_ON_ERROR)),
    'queue' => queue($input),
    'results' => results($input),
    default => throw new InvalidArgumentException("Unknown command {$command}."),
});

/**
 * @param  array<int, array{host: string, config: array<string, mixed>, pages: array<int, string>}>  $deployments
 */
function setup(Team $team, array $deployments): string
{
    $client = Client::query()->where('name', DevSeeder::CLIENT)->firstOrFail();
    $projects = [];

    foreach ($deployments as ['host' => $host, 'config' => $config, 'pages' => $pages]) {
        $project = new Project([
            'client_id' => $client->id,
            'name' => "Fixture {$host}",
            'domains' => [$host],
            'default_locale' => 'en',
            'locales' => ['en'],
        ]);
        $project->team_id = $team->id;
        $project->key = $config['project'];
        $project->save();

        foreach ($config['services'] as $service) {
            Service::query()->create([
                'project_id' => $project->id,
                'category_id' => Category::query()->where('project_id', $project->id)->where('key', $service['category'])->value('id'),
                'key' => $service['key'],
                'name' => ucfirst($service['key']),
                'vendor' => 'Fixture vendor',
                'description' => "The fixture's {$service['key']}.",
                'privacy_policy_url' => 'https://example.com/privacy',
                'hosts' => $service['hosts'],
                'cookies' => $service['cookies'],
                'storage' => $service['storage'],
                'consent_mode' => $service['consentMode'],
            ]);
        }

        ScanSettings::query()->create(['project_id' => $project->id, 'start_urls' => $pages, 'weekly' => true]);
        $projects[$host] = $project->id;
    }

    [$installation, $token] = ScannerInstallation::issue('e2e');

    return (string) json_encode(['projects' => $projects, 'token' => $token, 'secret' => $installation->secret]);
}

function queue(string $host): string
{
    $ids = [];
    foreach (Project::query()->orderBy('id')->get() as $project) {
        if ($host === '' || in_array($host, $project->domains, true)) {
            $ids[] = app(QueueScan::class)->execute($project, Scan::MANUAL)->id;
        }
    }

    return (string) json_encode($ids);
}

function results(string $driver): string
{
    $results = [];
    foreach (Project::query()->get() as $project) {
        $scan = Scan::query()->where('project_id', $project->id)->where('driver', $driver)->where('status', ScanStatus::Done)->with('findings')->orderByDesc('id')->first();
        $matcher = FindingMatcher::for($project);
        $results[$project->domains[0]] = [
            'result' => $scan?->result,
            'violations' => $scan?->findings->filter(fn ($finding): bool => $matcher->isViolation($finding))->pluck('name')->values()->all() ?? [],
            'alerted' => $scan !== null && Notification::query()->where('type', 'scans.violations')->where('data', 'like', "%{$scan->id}%")->exists(),
        ];
    }

    return (string) json_encode($results);
}
