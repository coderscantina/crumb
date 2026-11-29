<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Queries\Scan\ListFindings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(ListFindings::class)]
final class ListFindingsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function findings_are_matched_with_their_source_and_violations_come_first(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->serviceOn($project, 'analytics', ['key' => 'ga4', 'catalog_key' => 'google-analytics', 'cookies' => [['name' => '_ga*', 'retentionDays' => 730]], 'hosts' => ['*.tags.example']]);
        $this->serviceOn($project, 'necessary', ['key' => 'session', 'cookies' => [['name' => 'sid', 'retentionDays' => null]], 'hosts' => []]);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $this->findingOf($scan, ['name' => '_ga_X1', 'before_consent' => false]);
        $this->findingOf($scan, ['name' => 'sid', 'before_consent' => true]);
        $this->findingOf($scan, ['name' => 'chat_uid', 'before_consent' => true, 'ai' => ['category' => 'functional', 'vendor' => 'Chat Co', 'description' => 'Remembers the chat.']]);
        $this->findingOf($scan, ['type' => 'request', 'name' => 'eu.tags.example', 'scope' => null, 'before_consent' => true]);
        $this->findingOf($scan, ['name' => '_fbp', 'ocd' => ['category' => 'marketing', 'platform' => 'Meta', 'vendor' => 'Meta', 'description' => 'Ads.', 'retention' => '3 months', 'privacyPolicyUrl' => '']]);

        $findings = $this->postJson('/rq/subscribe', ['query' => 'scans.findings', 'args' => ['scanId' => $scan->id]])
            ->assertOk()->json('result.findings');
        $byName = array_column($findings, null, 'name');

        $this->assertSame(['chat_uid', 'eu.tags.example'], array_column(array_filter($findings, fn (array $f): bool => $f['violation']), 'name'));
        $this->assertSame(['chat_uid', 'eu.tags.example'], [$findings[0]['name'], $findings[1]['name']]);
        $this->assertSame(['service', 'ga4', 'google-analytics', 'analytics'], [$byName['_ga_X1']['source'], $byName['_ga_X1']['serviceKey'], $byName['_ga_X1']['serviceCatalogKey'], $byName['_ga_X1']['category']]);
        $this->assertFalse($byName['sid']['violation']);
        $this->assertSame(['ocd', 'Meta'], [$byName['_fbp']['source'], $byName['_fbp']['vendor']]);
        $this->assertSame(['ai', 'Chat Co', null], [$byName['chat_uid']['source'], $byName['chat_uid']['vendor'], $byName['chat_uid']['serviceKey']]);
    }

    #[Test]
    public function adding_a_service_pushes_the_finding_as_matched(): void
    {
        $user = $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $this->findingOf($scan, ['name' => 'chat_uid', 'before_consent' => true]);
        Reactive::fake();
        $this->actingAsSubscriber($user, 'scans.findings', ['scanId' => $scan->id]);

        $this->serviceOn($project, 'necessary', ['cookies' => [['name' => 'chat_uid', 'retentionDays' => 365]]]);

        Reactive::assertPushed('scans.findings', fn (mixed $result): bool => $result['findings'][0]['violation'] === false);
    }

    #[Test]
    public function a_client_reads_its_own_projects_findings_only(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $own = $this->scanOf($project, ScanStatus::Done);
        $other = $this->scanOf($this->projectFor(ClientRights::ReadOnly), ScanStatus::Done);
        $this->actingAs($this->clientPerson($project->client));

        $this->postJson('/rq/subscribe', ['query' => 'scans.findings', 'args' => ['scanId' => $own->id]])->assertOk();
        $this->postJson('/rq/subscribe', ['query' => 'scans.findings', 'args' => ['scanId' => $other->id]])->assertForbidden();
    }
}
