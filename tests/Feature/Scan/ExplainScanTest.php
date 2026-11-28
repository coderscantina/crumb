<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Ai\Actions\ExplainScan;
use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Services\Ai\Testing\FakeAiDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

/** Decision 0012: a client's people get the findings of their own project explained, nobody else's. */
#[CoversClass(ExplainScan::class)]
final class ExplainScanTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function a_client_gets_its_own_scan_explained_with_the_violations_in_the_prompt(): void
    {
        $project = $this->projectFor(ClientRights::ReadOnly);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $this->findingOf($scan, ['name' => 'chat_uid', 'before_consent' => true]);
        $this->actingAs($this->clientPerson($project->client));
        $driver = FakeAiDriver::swap('The chat ', 'widget runs early.');

        $response = $this->post('/api/ai/stream', ['action' => 'scans.explain', 'args' => ['scanId' => $scan->id]]);

        $response->assertOk();
        $this->assertStringContainsString('widget runs early.', $response->streamedContent());
        $this->assertStringContainsString('"name": "chat_uid"', $driver->userPrompt());
        $this->assertStringContainsString('"violation": true', $driver->userPrompt());
    }

    #[Test]
    public function another_clients_person_is_forbidden(): void
    {
        FakeAiDriver::swap();
        $scan = $this->scanOf($this->projectFor(ClientRights::ReadOnly), ScanStatus::Done);
        $this->actingAs($this->clientPerson($this->projectFor(ClientRights::ReadOnly)->client));

        $this->postJson('/api/ai/stream', ['action' => 'scans.explain', 'args' => ['scanId' => $scan->id]])->assertForbidden();
    }
}
