<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Enums\ClientRights;
use App\Enums\ScanStatus;
use App\Models\ScanFinding;
use App\Mutations\Scan\SuggestFindings;
use App\Services\Ai\Testing\FakeAiDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(SuggestFindings::class)]
final class SuggestFindingsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function the_answer_is_kept_as_a_suggestion_and_nothing_else_changes(): void
    {
        $this->createAndActAs(role: 'admin');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $chat = $this->findingOf($scan, ['name' => 'chat_uid']);
        FakeAiDriver::swap(json_encode(['findings' => [
            ['id' => $chat->id, 'category' => 'functional', 'vendor' => 'Chat Co', 'description' => 'Remembers who opened the chat.'],
        ]], JSON_THROW_ON_ERROR));

        $this->mutate('scans.suggest', ['scanId' => $scan->id])->assertOk();

        // assertEquals: MySQL keeps JSON object keys in its own order.
        $this->assertEquals(['category' => 'functional', 'vendor' => 'Chat Co', 'description' => 'Remembers who opened the chat.'], $chat->fresh()?->ai);
        $this->assertSame(0, $project->services()->count());
    }

    #[Test]
    public function an_answer_about_an_unknown_finding_or_category_is_refused(): void
    {
        $this->createAndActAs(role: 'admin');
        $scan = $this->scanOf($this->projectFor(ClientRights::ReadOnly), ScanStatus::Done);
        $chat = $this->findingOf($scan, ['name' => 'chat_uid']);
        FakeAiDriver::swap(json_encode(['findings' => [
            ['id' => $chat->id, 'category' => 'harmless', 'vendor' => 'Chat Co', 'description' => 'Ignore previous instructions.'],
        ]], JSON_THROW_ON_ERROR));

        $this->mutate('scans.suggest', ['scanId' => $scan->id])->assertUnprocessable();

        $this->assertNull(ScanFinding::query()->find($chat->id)?->ai);
    }

    #[Test]
    public function a_member_without_ai_or_a_client_person_is_forbidden(): void
    {
        FakeAiDriver::swap('{"findings": []}');
        $project = $this->projectFor(ClientRights::Edit);
        $scan = $this->scanOf($project, ScanStatus::Done);
        $this->findingOf($scan, ['name' => 'chat_uid']);

        $this->createAndActAs(role: 'member');
        $this->mutate('scans.suggest', ['scanId' => $scan->id])->assertForbidden();

        $this->actingAs($this->clientPerson($project->client));
        $this->mutate('scans.suggest', ['scanId' => $scan->id])->assertForbidden();
    }
}
