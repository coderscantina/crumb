<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Enums\ClientRights;
use App\Models\ConsentRecord;
use App\Policies\ConsentRecordPolicy;
use App\Queries\ConsentRecord\LookupConsentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(LookupConsentRecord::class)]
#[CoversClass(ConsentRecordPolicy::class)]
final class LookupTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    private const string ID = '3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c';

    #[Test]
    public function every_record_of_a_consent_id_comes_back_oldest_first(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        ConsentRecord::factory()->choosing(['analytics' => true, 'marketing' => true])->create(['project_id' => $project->id, 'consent_id' => self::ID, 'created_at' => '2026-11-01 10:00:00']);
        ConsentRecord::factory()->choosing(['analytics' => true, 'marketing' => false])->create(['project_id' => $project->id, 'consent_id' => self::ID, 'created_at' => '2026-11-20 10:00:00', 'config_version' => 2, 'region' => 'AT']);
        ConsentRecord::factory()->create(['project_id' => $project->id]);

        // Visitors quote what they see; the lookup does not care about case.
        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => strtoupper(self::ID)]])
            ->assertOk()
            ->assertJsonCount(2, 'result')
            ->assertJsonPath('result.0.recordedAt', '2026-11-01T10:00:00+00:00')
            ->assertJsonPath('result.1.configVersion', 2)
            ->assertJsonPath('result.1.accepted', ['analytics'])
            ->assertJsonPath('result.1.rejected', ['marketing'])
            ->assertJsonPath('result.1.region', 'AT')
            ->assertJsonPath('result.1.projectKey', $project->key)
            ->assertJsonPath('result.1.clientName', $project->client->name)
            ->assertJsonPath('result.1.ip', '203.0.113.0');
    }

    #[Test]
    public function a_clients_person_looks_up_within_their_own_client_only(): void
    {
        $this->createAndActAs(role: 'owner');
        $ours = $this->projectFor(ClientRights::Edit);
        $theirs = $this->projectFor(ClientRights::Edit);
        ConsentRecord::factory()->create(['project_id' => $ours->id, 'consent_id' => self::ID]);
        ConsentRecord::factory()->create(['project_id' => $theirs->id, 'consent_id' => self::ID]);

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => self::ID]])->assertOk()->assertJsonCount(2, 'result');

        $this->actingAs($this->clientPerson($ours->client));
        $lookup = fn (?string $clientId) => $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => self::ID, 'clientId' => $clientId]]);

        $lookup($ours->client_id)->assertOk()->assertJsonCount(1, 'result')->assertJsonPath('result.0.projectId', $ours->id);
        $lookup($theirs->client_id)->assertForbidden();
        $lookup(null)->assertForbidden();
    }

    #[Test]
    public function a_consent_id_must_be_a_uuid(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => "' or 1=1"]])->assertUnprocessable();
    }
}
