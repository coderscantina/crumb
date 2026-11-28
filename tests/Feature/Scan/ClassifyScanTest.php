<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Ai\Actions\ClassifyScan;
use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Services\Ai\Testing\FakeAiDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

/**
 * The classifier sees only what nothing else explains, fenced as data, and
 * runs for the agency's people who may edit the project and use AI.
 */
#[CoversClass(ClassifyScan::class)]
final class ClassifyScanTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function it_asks_about_unexplained_findings_only(): void
    {
        $this->createAndActAs(role: 'admin');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $this->serviceOn($project, 'analytics', ['cookies' => [['name' => '_ga', 'retentionDays' => 730]]]);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $this->findingOf($scan, ['name' => 'chat_uid']);
        $this->findingOf($scan, ['name' => '_ga']);
        $this->findingOf($scan, ['name' => '_fbp', 'ocd' => ['category' => 'marketing', 'platform' => 'Meta', 'vendor' => 'Meta', 'description' => 'Ads.', 'retention' => '', 'privacyPolicyUrl' => '']]);
        $driver = FakeAiDriver::swap('{"findings": []}');

        // The stream only runs once its content is read.
        $this->post('/api/ai/stream', ['action' => 'scans.classify', 'args' => ['scanId' => $scan->id]])->assertOk()->streamedContent();

        $prompt = $driver->userPrompt();
        $this->assertStringContainsString('chat_uid', $prompt);
        $this->assertStringNotContainsString('_ga', $prompt);
        $this->assertStringNotContainsString('_fbp', $prompt);
    }

    #[Test]
    public function a_member_without_ai_or_a_client_person_is_forbidden(): void
    {
        FakeAiDriver::swap();
        $project = $this->projectFor(ClientRights::Edit);
        $scan = $this->scanOf($project, ScanStatus::Done);

        $this->createAndActAs(role: 'member');
        $this->postJson('/api/ai/stream', ['action' => 'scans.classify', 'args' => ['scanId' => $scan->id]])->assertForbidden();

        $this->actingAs($this->clientPerson($project->client));
        $this->postJson('/api/ai/stream', ['action' => 'scans.classify', 'args' => ['scanId' => $scan->id]])->assertForbidden();
    }
}
