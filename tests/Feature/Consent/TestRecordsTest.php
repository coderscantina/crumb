<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Actions\Consent\ExportConsentRecords;
use App\Actions\Consent\RecordConsent;
use App\Actions\Consent\RollUpConsentRecords;
use App\Console\Commands\PurgeConsentRecordsCommand;
use App\Models\ConsentRecord;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\RecordsConsent;
use Tests\TestCase;

/** Decision 0026: a test environment's records are proof of nothing a client hands over. */
#[CoversClass(RecordConsent::class)]
#[CoversClass(RollUpConsentRecords::class)]
#[CoversClass(ExportConsentRecords::class)]
#[CoversClass(PurgeConsentRecordsCommand::class)]
final class TestRecordsTest extends TestCase
{
    use PublishesProjects;
    use RecordsConsent;
    use RefreshDatabase;

    #[Test]
    public function a_test_environments_beacon_is_recorded_as_test_and_left_out_of_exports_and_statistics(): void
    {
        $this->travelTo('2026-11-28 10:15:00');
        $this->createAndActAs(role: 'member');
        $production = $this->publishedProject($this->team());
        $environment = $this->publishedProject($this->team());
        $environment->parent_id = $production->id;
        $environment->environment = 'relaunch';
        $environment->client_id = $production->client_id;
        $environment->save();

        $this->sendBeacon($this->beaconFor($production))->assertNoContent();
        $this->sendBeacon($this->beaconFor($environment))->assertNoContent();

        $this->assertSame([$production->id => false, $environment->id => true], ConsentRecord::query()->pluck('test', 'project_id')->all());
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.list', 'args' => ['projectId' => $environment->id]])
            ->assertOk()
            ->assertJsonPath('result.data.0.test', true);

        $this->artisan('consent:rollup --lag=0')->assertSuccessful();
        $this->assertSame([$production->id], DB::table(RollUpConsentRecords::TABLE)->distinct()->pluck('project_id')->all());

        $csv = $this->get("/api/consent-records/export?format=csv&clientId={$production->client_id}")->assertOk()->streamedContent();
        $this->assertStringContainsString($production->key, $csv);
        $this->assertStringNotContainsString($environment->key, $csv);
    }

    #[Test]
    public function the_purge_removes_test_records_after_thirty_days_and_keeps_production_records(): void
    {
        $production = Project::factory()->create();
        ConsentRecord::factory()->create(['project_id' => $production->id, 'created_at' => now()->subDays(31)]);
        $old = ConsentRecord::factory()->create(['project_id' => $production->id, 'created_at' => now()->subDays(31), 'test' => true]);
        $recent = ConsentRecord::factory()->create(['project_id' => $production->id, 'created_at' => now()->subDays(29), 'test' => true]);

        $this->artisan('consent:purge')->assertSuccessful();

        $this->assertNull(ConsentRecord::query()->withoutTeamScope()->find($old->id));
        $this->assertNotNull(ConsentRecord::query()->withoutTeamScope()->find($recent->id));
        $this->assertSame(2, ConsentRecord::query()->withoutTeamScope()->count());
    }
}
