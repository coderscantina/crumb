<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\ClientRights;
use App\Models\ConsentRecord;
use App\Models\ConsentSetting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Registry\Catalog;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * Decision 0003 for consent records: an admin of team A reads nothing of
 * team B's records, settings, stats or exports and changes nothing there,
 * and a client's person reaches nothing of another client in their own
 * team. Every consent operation is listed; a new one without a case fails.
 */
final class CrossTeamConsentTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;

    private const array FEATURES = ['consentRecords.', 'consentSettings.'];

    private const string ID = '3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c';

    #[Test]
    public function every_consent_operation_has_a_case_here(): void
    {
        $catalog = app(Catalog::class);
        $ours = array_values(array_filter(
            [...array_keys($catalog->queries()), ...array_keys($catalog->mutations())],
            fn (string $name): bool => array_any(self::FEATURES, fn (string $prefix): bool => str_starts_with($name, $prefix)),
        ));

        $this->assertEqualsCanonicalizing(['consentRecords.list', 'consentRecords.lookup', 'consentRecords.stats', 'consentSettings.show', 'consentSettings.update'], $ours);
    }

    #[Test]
    public function an_admin_of_another_team_reaches_nothing_and_changes_nothing(): void
    {
        $teamB = Team::factory()->create();
        $project = $this->projectFor(ClientRights::Edit, $teamB);
        ConsentRecord::factory()->create(['project_id' => $project->id, 'consent_id' => self::ID]);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();
        $settings = new ConsentSetting(['retention_months' => 12]);
        $settings->team_id = $teamB->id;
        $settings->save();

        $this->createAndActAs(role: 'admin');

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => self::ID]])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => self::ID, 'clientId' => $project->client_id]])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $project->id, 'days' => 30]])->assertNotFound();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['clientId' => $project->client_id, 'days' => 30]])->assertNotFound();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.list', 'args' => ['projectId' => $project->id]])->assertNotFound();
        // The whole team is team A, which has no records.
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['days' => 30]])->assertOk()->assertJsonPath('result.current.records.29', 0);
        $this->postJson('/rq/subscribe', ['query' => 'consentSettings.show'])->assertOk()->assertJsonPath('result.retentionMonths', 36);
        $this->mutate('consentSettings.update', ['retentionMonths' => 1])->assertOk();
        $this->get("/api/consent-records/export?format=csv&projectId={$project->id}")->assertNotFound();
        $this->get("/api/consent-records/export?format=csv&clientId={$project->client_id}")->assertNotFound();

        $this->assertSame(12, ConsentSetting::retentionMonths($teamB->id));
        $this->assertSame(1, ConsentRecord::query()->withoutTeamScope()->where('team_id', $teamB->id)->count());
    }

    #[Test]
    public function a_clients_person_reaches_nothing_of_another_client_in_the_team(): void
    {
        $this->createAndActAs(role: 'owner');
        $ours = $this->projectFor(ClientRights::Edit);
        $theirs = $this->projectFor(ClientRights::Edit);
        ConsentRecord::factory()->create(['project_id' => $theirs->id, 'consent_id' => self::ID]);
        $this->artisan('consent:rollup --lag=0')->assertSuccessful();

        $this->actingAs($this->clientPerson($ours->client));

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => self::ID, 'clientId' => $ours->client_id]])->assertOk()->assertJsonCount(0, 'result');
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => self::ID, 'clientId' => $theirs->client_id]])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $theirs->id, 'days' => 30]])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['projectId' => $ours->id, 'days' => 30]])->assertOk();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.list', 'args' => ['projectId' => $theirs->id]])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.list', 'args' => ['projectId' => $ours->id]])->assertOk()->assertJsonCount(0, 'result.data');
        // One client's statistics, or the whole team's: only their own client's.
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['clientId' => $ours->client_id, 'days' => 30]])->assertOk()->assertJsonPath('result.current.records.29', 0);
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['clientId' => $theirs->client_id, 'days' => 30]])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.stats', 'args' => ['days' => 30]])->assertForbidden();
        $this->postJson('/rq/subscribe', ['query' => 'consentSettings.show'])->assertOk();
        $this->mutate('consentSettings.update', ['retentionMonths' => 1])->assertForbidden();
        $this->get("/api/consent-records/export?format=csv&projectId={$theirs->id}")->assertForbidden();
        $this->get("/api/consent-records/export?format=csv&clientId={$theirs->client_id}")->assertForbidden();

        $this->assertSame(0, ConsentSetting::query()->withoutTeamScope()->count());
    }
}
