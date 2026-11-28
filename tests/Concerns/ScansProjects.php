<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Category;
use App\Models\Project;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\ScannerInstallation;
use App\Models\Service;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scans, results and scanner installations for the scanner tests. Builds on
 * PublishesProjects for projects, clients and their people.
 */
trait ScansProjects
{
    /** A public address as an IP literal, so nothing is resolved in a test. */
    protected const string SITE = '93.184.215.14';

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function scanOf(Project $project, ScanStatus $status = ScanStatus::Queued, ScanDriver $driver = ScanDriver::Worker, array $attributes = []): Scan
    {
        $scan = new Scan(['project_id' => $project->id, 'driver' => $driver, 'trigger' => Scan::MANUAL, 'status' => $status, ...$attributes]);
        $scan->team_id = $project->team_id;
        $scan->save();

        return $scan;
    }

    /**
     * @return array{0: ScannerInstallation, 1: string}
     */
    protected function installation(string $name = 'worker'): array
    {
        return ScannerInstallation::issue($name);
    }

    /**
     * One page scan of `$defs/PageScan`, with what the tests look for.
     *
     * @param  array<int, string>  $cookies
     * @param  array<int, string>  $storage
     * @param  array<int, string>  $hosts
     * @return array<string, mixed>
     */
    protected function pageScan(string $url, string $pass, array $cookies = [], array $storage = [], array $hosts = []): array
    {
        return [
            'url' => $url,
            'pass' => $pass,
            'cookies' => array_map(fn (string $name): array => [
                'name' => $name, 'domain' => self::SITE, 'path' => '/', 'lifetime' => 3600,
                'httpOnly' => false, 'secure' => true, 'sameSite' => 'Lax',
            ], $cookies),
            'storage' => array_map(fn (string $key): array => ['type' => 'local', 'key' => $key], $storage),
            'requests' => array_map(fn (string $host): array => ['host' => $host, 'initiator' => null], $hosts),
        ];
    }

    /**
     * A `$defs/ScanResult` for a claimed scan.
     *
     * @param  array<int, array<string, mixed>>  $pages
     * @param  array<int, array<string, mixed>>  $errors
     * @return array<string, mixed>
     */
    protected function resultFor(Scan $scan, array $pages, array $errors = []): array
    {
        return [
            'job' => $scan->jobId(),
            'driver' => $scan->driver->value,
            'startedAt' => '2026-11-28T12:00:00Z',
            'finishedAt' => '2026-11-28T12:00:10Z',
            'pages' => $pages,
            'errors' => $errors,
        ];
    }

    /**
     * @return TestResponse<Response>
     */
    protected function postResult(string $token, string $secret, string $body): TestResponse
    {
        return $this->call('POST', '/api/scanner/results', server: [
            'HTTP_AUTHORIZATION' => "Bearer {$token}",
            'HTTP_X_CRUMB_SIGNATURE' => hash_hmac('sha256', $body, $secret),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $body);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function serviceOn(Project $project, string $category, array $attributes = []): Service
    {
        return Service::factory()->create([
            'project_id' => $project->id,
            'team_id' => $project->team_id,
            'category_id' => Category::query()->withoutTeamScope()->where('project_id', $project->id)->where('key', $category)->value('id'),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function findingOf(Scan $scan, array $attributes): ScanFinding
    {
        $finding = new ScanFinding([
            'scan_id' => $scan->id, 'type' => 'cookie', 'scope' => self::SITE, 'before_consent' => false,
            'after_consent' => true, 'pages' => ['https://'.self::SITE.'/'], 'details' => [], ...$attributes,
        ]);
        $finding->team_id = $scan->team_id;
        $finding->save();

        return $finding;
    }
}
