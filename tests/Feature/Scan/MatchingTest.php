<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\FindingMatcher;
use App\Actions\Scanning\OpenCookieDatabase;
use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(FindingMatcher::class)]
#[CoversClass(OpenCookieDatabase::class)]
final class MatchingTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function findings_match_services_the_way_the_runtime_blocks_them(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->serviceOn($project, 'marketing', ['key' => 'youtube', 'hosts' => ['*.youtube.example'], 'cookies' => [], 'storage' => [['type' => 'local', 'key' => 'yt-*']]]);
        $this->serviceOn($project, 'analytics', ['key' => 'ga4', 'hosts' => ['tags.example'], 'cookies' => [['name' => '_ga_*', 'retentionDays' => 730]]]);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $matcher = FindingMatcher::for($project);
        $match = fn (array $finding): ?string => $matcher->service($this->findingOf($scan, $finding))?->key;

        $this->assertSame('ga4', $match(['name' => '_ga_ABC']));
        $this->assertNull($match(['name' => '_ga']));
        $this->assertSame('youtube', $match(['name' => 'YSC', 'scope' => '.www.youtube.example']));
        $this->assertSame('youtube', $match(['type' => 'storage', 'name' => 'yt-player', 'scope' => 'local']));
        $this->assertNull($match(['type' => 'storage', 'name' => 'yt-player', 'scope' => 'session']));
        $this->assertSame('ga4', $match(['type' => 'request', 'name' => 'tags.example', 'scope' => null]));
        $this->assertNull($match(['type' => 'request', 'name' => 'eu.tags.example', 'scope' => null]));
        $this->assertNull($match(['type' => 'request', 'name' => 'youtube.example', 'scope' => null]));
    }

    #[Test]
    public function only_a_necessary_service_may_set_something_before_consent(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->serviceOn($project, 'necessary', ['cookies' => [['name' => 'sid', 'retentionDays' => null]], 'hosts' => []]);
        $this->serviceOn($project, 'analytics', ['cookies' => [['name' => '_ga', 'retentionDays' => 730]], 'hosts' => []]);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $matcher = FindingMatcher::for($project);
        $violation = fn (array $finding): bool => $matcher->isViolation($this->findingOf($scan, $finding));

        $this->assertFalse($violation(['name' => 'sid', 'before_consent' => true]));
        $this->assertTrue($violation(['name' => '_ga', 'before_consent' => true]));
        $this->assertTrue($violation(['name' => 'unknown', 'before_consent' => true]));
        $this->assertFalse($violation(['name' => 'unknown', 'before_consent' => false]));
    }

    #[Test]
    public function the_open_cookie_database_prefers_an_exact_name_and_then_the_longest_prefix(): void
    {
        $ocd = new OpenCookieDatabase;

        $this->assertSame(['analytics', 'Google Analytics'], [$ocd->lookup('_ga')['category'] ?? null, $ocd->lookup('_ga')['platform'] ?? null]);
        $this->assertSame('Google Analytics', $ocd->lookup('_ga_XYZ123')['platform'] ?? null);
        $this->assertSame('marketing', $ocd->lookup('_fbp')['category'] ?? null);
        $this->assertNull($ocd->lookup('chat_uid'));
    }
}
