<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Actions\Consent\ExportConsentRecords;
use App\Enums\ClientRights;
use App\Http\Controllers\ConsentRecords\ExportConsentRecordController;
use App\Models\ConsentRecord;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(ExportConsentRecordController::class)]
#[CoversClass(ExportConsentRecords::class)]
final class ExportTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    /** @return list<list<string>> */
    private function csv(string $url): array
    {
        $body = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $lines = array_filter(explode("\n", str_replace(["\u{FEFF}", "\r"], '', $body)), fn (string $line): bool => $line !== '');

        return array_values(array_map(fn (string $line): array => str_getcsv($line, escape: ''), $lines));
    }

    /**
     * The columns the file must carry for a stored record, read back from the database.
     *
     * @return list<string>
     */
    private function stored(ConsentRecord $record): array
    {
        $record = ConsentRecord::query()->with('project')->findOrFail($record->id);

        return [
            $record->created_at->format('Y-m-d H:i:s'), $record->consent_id, "{$record->project->name} ({$record->project->key})",
            (string) $record->config_version, $record->mode->value, $record->region ?? '', $record->gpc ? 'yes' : 'no',
            implode(' ', array_keys(array_filter($record->choices))),
            implode(' ', array_keys(array_filter($record->choices, fn (bool $accepted): bool => ! $accepted))),
            $record->tc_string ?? '', $record->ac_string ?? '', $record->ip ?? '', $record->browser, $record->variant ?? '', implode(' ', $record->services ?? []),
        ];
    }

    /** @return array{Project, Project, list<ConsentRecord>} */
    private function records(): array
    {
        $this->createAndActAs(role: 'member');
        $shop = $this->projectFor(ClientRights::Approve);
        $blog = Project::factory()->create(['team_id' => $shop->team_id, 'client_id' => $shop->client_id, 'name' => 'Blog']);

        return [$shop, $blog, [
            ConsentRecord::factory()->choosing(['analytics' => true, 'marketing' => false])->create(['project_id' => $shop->id, 'created_at' => '2026-11-01 08:00:00', 'region' => 'AT']),
            ConsentRecord::factory()->choosing(['analytics' => false, 'marketing' => false])->create(['project_id' => $blog->id, 'created_at' => '2026-11-02 09:30:00', 'mode' => 'opt-out', 'region' => 'US-CA', 'gpc' => true, 'ip' => '2001:db8:abcd::', 'browser' => 'Safari']),
            ConsentRecord::factory()->create(['project_id' => $shop->id, 'created_at' => '2026-11-03 23:59:59', 'tc_string' => 'CQAbc.IAAA', 'ac_string' => '2~70.89~dv.108', 'config_version' => 2, 'variant' => 'b']),
        ]];
    }

    #[Test]
    public function a_project_csv_holds_exactly_its_stored_records_oldest_first(): void
    {
        [$shop, , $records] = $this->records();

        $rows = $this->csv("/api/consent-records/export?format=csv&projectId={$shop->id}");

        $this->assertSame(['Recorded at (UTC)', 'Consent ID', 'Project', 'Config version', 'Mode', 'Region', 'GPC', 'Accepted', 'Rejected', 'TC string', 'AC string', 'Network', 'Browser', 'Experiment variant', 'Accepted services in rejected categories'], $rows[0]);
        $this->assertSame([$this->stored($records[0]), $this->stored($records[2])], array_slice($rows, 1));
    }

    #[Test]
    public function a_client_csv_holds_every_project_of_the_client_and_honours_the_days(): void
    {
        [$shop, , $records] = $this->records();
        ConsentRecord::factory()->create(['project_id' => $this->projectFor(ClientRights::Approve)->id]);

        $rows = $this->csv("/api/consent-records/export?format=csv&clientId={$shop->client_id}");
        $this->assertSame(array_map($this->stored(...), $records), array_slice($rows, 1));

        $days = $this->csv("/api/consent-records/export?format=csv&clientId={$shop->client_id}&from=2026-11-02&to=2026-11-03");
        $this->assertSame([$this->stored($records[1]), $this->stored($records[2])], array_slice($days, 1));
    }

    #[Test]
    public function a_csv_honours_the_outcome_and_the_region_like_the_list(): void
    {
        [$shop, , $records] = $this->records();
        $url = "/api/consent-records/export?format=csv&clientId={$shop->client_id}";

        $this->assertSame([$this->stored($records[2])], array_slice($this->csv("{$url}&outcome=accepted"), 1));
        $this->assertSame([$this->stored($records[1])], array_slice($this->csv("{$url}&outcome=rejected"), 1));
        $this->assertSame([$this->stored($records[0])], array_slice($this->csv("{$url}&outcome=partial"), 1));
        $inPart = ConsentRecord::factory()->choosing(['analytics' => false, 'functional' => false])->create(['project_id' => $shop->id, 'created_at' => '2026-11-04 10:00:00', 'region' => 'AT', 'services' => ['youtube', 'maps']]);
        $this->assertSame([$this->stored($records[1])], array_slice($this->csv("{$url}&outcome=rejected"), 1));
        $this->assertSame([$this->stored($records[0]), $this->stored($inPart)], array_slice($this->csv("{$url}&outcome=partial"), 1));
        $this->assertSame([$this->stored($records[1])], array_slice($this->csv("{$url}&region=US-CA"), 1));
        $this->assertSame([$this->stored($records[2])], array_slice($this->csv("{$url}&region=none"), 1));
        $this->getJson("{$url}&region=de")->assertUnprocessable();
        $this->getJson("{$url}&outcome=maybe")->assertUnprocessable();
    }

    #[Test]
    public function the_pdf_opens_and_shows_the_stored_records(): void
    {
        [$shop, , $records] = $this->records();
        $pdf = $this->get("/api/consent-records/export?format=pdf&clientId={$shop->client_id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->streamedContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        if (! is_executable('/opt/homebrew/bin/pdftotext') && ! is_executable('/usr/bin/pdftotext')) {
            $this->markTestSkipped('pdftotext (poppler) is not installed, so the PDF text cannot be read back.');
        }

        // -raw keeps a cell's text together when the table wraps it.
        $process = new Process(['pdftotext', '-raw', '-', '-'], env: ['PATH' => '/opt/homebrew/bin:/usr/bin:/bin']);
        $process->setInput($pdf)->mustRun();
        // The table wraps long cells; compare without whitespace.
        $text = (string) preg_replace('/\s+/', '', $process->getOutput());
        $flat = fn (string $value): string => (string) preg_replace('/\s+/', '', $value);

        $this->assertStringContainsString($flat("Consent records: {$shop->client->name}"), $text);
        foreach ($records as $record) {
            $this->assertStringContainsString($record->consent_id, $text);
            $this->assertStringContainsString($flat($record->created_at->format('Y-m-d H:i:s')), $text);
        }
        $this->assertStringContainsString('2001:db8:abcd::', $text);
        $this->assertStringContainsString('US-CA', $text);
        $this->assertStringContainsString($flat('Experiment variant b'), $text);
    }

    #[Test]
    public function a_pdf_stops_at_its_cap_and_says_so(): void
    {
        [$shop] = $this->records();
        ConsentRecord::factory()->count(ExportConsentRecords::PDF_ROWS - 1)->create(['project_id' => $shop->id, 'team_id' => $shop->team_id, 'created_at' => '2026-10-01 00:00:00']);

        $this->get("/api/consent-records/export?format=pdf&projectId={$shop->id}&from=2026-10-01&to=2026-10-31")->assertOk()->assertHeaderMissing('X-Export-Truncated');
        $this->get("/api/consent-records/export?format=pdf&projectId={$shop->id}")->assertOk()->assertHeader('X-Export-Truncated', '1');
        $this->get("/api/consent-records/export?format=csv&projectId={$shop->id}")->assertOk()->assertHeaderMissing('X-Export-Truncated');
    }

    #[Test]
    public function it_takes_one_project_or_one_client_and_a_known_format(): void
    {
        [$shop] = $this->records();

        $this->getJson("/api/consent-records/export?format=xlsx&projectId={$shop->id}")->assertUnprocessable();
        $this->getJson('/api/consent-records/export?format=csv')->assertUnprocessable();
        $this->getJson("/api/consent-records/export?format=csv&projectId={$shop->id}&clientId={$shop->client_id}")->assertUnprocessable();
        $this->getJson("/api/consent-records/export?format=csv&projectId={$shop->id}&from=2026-11-05&to=2026-11-01")->assertUnprocessable();
    }

    #[Test]
    public function a_clients_person_exports_their_own_client_only(): void
    {
        [$shop] = $this->records();
        $other = $this->projectFor(ClientRights::Edit);

        $this->actingAs($this->clientPerson($shop->client));

        $this->get("/api/consent-records/export?format=csv&clientId={$shop->client_id}")->assertOk();
        $this->get("/api/consent-records/export?format=csv&projectId={$shop->id}")->assertOk();
        $this->get("/api/consent-records/export?format=csv&clientId={$other->client_id}")->assertForbidden();
        $this->get("/api/consent-records/export?format=csv&projectId={$other->id}")->assertForbidden();
    }
}
