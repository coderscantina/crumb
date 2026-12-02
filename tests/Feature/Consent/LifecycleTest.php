<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Actions\Consent\ExportConsentRecords;
use App\Console\Commands\ExportConsentRecordsCommand;
use App\Console\Commands\PurgeConsentRecordsCommand;
use App\Models\ConsentRecord;
use App\Models\ConsentSetting;
use App\Models\Project;
use App\Models\Team;
use App\Queries\ConsentRecord\LookupConsentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Consent records outlive their project and team (decision 0016): they stay
 * until the team's retention runs out, and the operator exports those of a
 * deleted team with `consent:export`.
 */
#[CoversClass(PurgeConsentRecordsCommand::class)]
#[CoversClass(ExportConsentRecordsCommand::class)]
#[CoversClass(ExportConsentRecords::class)]
#[CoversClass(LookupConsentRecord::class)]
final class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function records_of_a_deleted_project_and_team_stay_until_the_teams_retention_runs_out(): void
    {
        $this->travelTo('2030-06-15 03:00:00');
        $team = Team::factory()->create();
        $settings = new ConsentSetting(['retention_months' => 12]);
        $settings->team_id = $team->id;
        $settings->save();
        $kept = Project::factory()->create(['team_id' => $team->id]);
        $deleted = Project::factory()->create(['team_id' => $team->id]);
        ConsentRecord::factory()->create(['project_id' => $deleted->id, 'created_at' => '2029-06-15 02:59:59']);
        $young = ConsentRecord::factory()->create(['project_id' => $deleted->id, 'created_at' => '2030-01-01 00:00:00']);
        $live = ConsentRecord::factory()->create(['project_id' => $kept->id, 'created_at' => '2029-06-15 03:00:01']);

        $deleted->delete();
        $this->artisan('consent:purge')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$young->id, $live->id], $this->recordIds());

        // The team goes too; its 12 months still hold, not the default 36.
        $this->deleteTeam($team);
        $this->assertEqualsCanonicalizing([$young->id, $live->id], $this->recordIds());
        $this->assertSame(12, ConsentSetting::retentionMonths($team->id));

        $this->travelTo('2030-06-15 03:00:02');
        $this->artisan('consent:purge')->assertSuccessful();
        $this->assertSame([$young->id], $this->recordIds());
        $this->assertSame(12, ConsentSetting::retentionMonths($team->id));

        // With its last record gone, nothing of the team is left.
        $this->travelTo('2031-01-01 03:00:00');
        $this->artisan('consent:purge')->expectsOutputToContain('Deleted 1 consent record(s)')->assertSuccessful();
        $this->assertSame([], $this->recordIds());
        $this->assertSame(0, ConsentSetting::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function the_admin_lookup_leaves_out_records_of_a_deleted_project(): void
    {
        $this->createAndActAs(role: 'owner');
        $kept = Project::factory()->create(['team_id' => $this->team()->id]);
        $deleted = Project::factory()->create(['team_id' => $this->team()->id]);
        $consentId = '3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c';
        $live = ConsentRecord::factory()->create(['project_id' => $kept->id, 'consent_id' => $consentId]);
        ConsentRecord::factory()->create(['project_id' => $deleted->id, 'consent_id' => $consentId]);
        $deleted->delete();

        $this->postJson('/rq/subscribe', ['query' => 'consentRecords.lookup', 'args' => ['consentId' => $consentId]])
            ->assertOk()
            ->assertJsonCount(1, 'result')
            ->assertJsonPath('result.0.id', $live->id);
    }

    #[Test]
    public function the_operator_lists_deleted_teams_and_exports_their_records_as_the_admin_csv(): void
    {
        $team = Team::factory()->create();
        $project = Project::factory()->create(['team_id' => $team->id, 'name' => 'Shop']);
        $gone = Project::factory()->create(['team_id' => $team->id]);
        $first = ConsentRecord::factory()->choosing(['analytics' => true, 'marketing' => false])
            ->create(['project_id' => $project->id, 'created_at' => '2026-11-01 08:00:00', 'region' => 'AT']);
        $second = ConsentRecord::factory()->create(['project_id' => $gone->id, 'created_at' => '2026-11-02 09:30:00', 'tc_string' => 'CQAbc.IAAA']);
        ConsentRecord::factory()->create(['project_id' => Project::factory()->create()->id]);

        $this->artisan('consent:export')->expectsOutputToContain('No deleted team has consent records left')->assertSuccessful();

        $gone->delete();
        $file = tempnam(sys_get_temp_dir(), 'consent');
        $this->artisan('consent:export', ['team' => $team->id, '--output' => $file])->assertSuccessful();
        $rows = $this->readCsv($file);

        $this->assertSame(['Recorded at (UTC)', 'Consent ID', 'Project', 'Config version', 'Mode', 'Region', 'GPC', 'Accepted', 'Rejected', 'TC string', 'AC string', 'Network', 'Browser', 'Experiment variant', 'Accepted services in rejected categories'], $rows[0]);
        $this->assertSame([
            ['2026-11-01 08:00:00', $first->consent_id, "Shop ({$project->key})", '1', 'opt-in', 'AT', 'no', 'analytics', 'marketing', '', '', '203.0.113.0', 'Firefox', '', ''],
            ['2026-11-02 09:30:00', $second->consent_id, $gone->id, '1', 'opt-in', '', 'no', 'analytics functional marketing', '', 'CQAbc.IAAA', '', '203.0.113.0', 'Firefox', '', ''],
        ], array_slice($rows, 1));

        // With the team gone its projects are too: every row names the project id.
        $this->deleteTeam($team);
        $this->artisan('consent:export')
            ->expectsTable(['Team', 'Records', 'First', 'Last'], [[$team->id, 2, '2026-11-01 08:00:00', '2026-11-02 09:30:00']])
            ->assertSuccessful();
        $this->artisan('consent:export', ['team' => $team->id, '--output' => $file, '--from' => '2026-11-01', '--to' => '2026-11-01'])->assertSuccessful();
        $this->assertSame([[$first->consent_id, $project->id]], array_map(fn (array $row): array => [$row[1], $row[2]], array_slice($this->readCsv($file), 1)));
        unlink($file);

        $this->artisan('consent:export', ['team' => $team->id, '--from' => '2026-13-01'])->assertExitCode(2);
        $this->artisan('consent:export', ['team' => '01jz0000000000000000000000'])->assertFailed();
    }

    /** Projects first: on MySQL a client's projects restrict deleting it. */
    private function deleteTeam(Team $team): void
    {
        Project::query()->withoutTeamScope()->where('team_id', $team->id)->get()->each->delete();
        $team->delete();
    }

    /** @return list<string> */
    private function recordIds(): array
    {
        return ConsentRecord::query()->withoutTeamScope()->pluck('id')->all();
    }

    /** @return list<list<string>> */
    private function readCsv(string $file): array
    {
        $lines = array_filter(explode("\n", str_replace(["\u{FEFF}", "\r"], '', (string) file_get_contents($file))), fn (string $line): bool => $line !== '');

        return array_values(array_map(fn (string $line): array => str_getcsv($line, escape: ''), $lines));
    }
}
