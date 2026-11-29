<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Publishing\CompileProject;
use App\Actions\Publishing\DescribeChanges;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\Service;
use App\Models\Team;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

/**
 * The settings of 0023 the admin sets and a publish compiles: publisher
 * restrictions, the re-ask after an accept, the TCF load mode and advanced
 * Consent Mode.
 */
#[CoversClass(CompileProject::class)]
#[CoversClass(DescribeChanges::class)]
final class TcfOptionsTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use SyncsVendorList;

    private Filesystem $disk;

    private Project $project;

    private Service $ads;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
        $this->syncVendorList();
        $this->project = $this->projectFor(ClientRights::Edit);
        $this->project->update(['privacy_policy_url' => 'https://example.com/privacy', 'theme' => self::TCF_THEME]);
        $this->ads = Service::factory()->in('marketing')->create(['project_id' => $this->project->id, 'key' => 'ads', 'consent_mode' => ['ad_storage']]);
        $this->saveTcf([]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveTcf(array $changes, bool $enabled = true): void
    {
        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id,
            'version' => $this->project->tcfSetting()->value('version') ?? 0,
            'enabled' => $enabled,
            'vendors' => [8, 21, 755],
            'publisherCountryCode' => 'AT',
            'services' => [['id' => $this->ads->id, 'tcfVendor' => 755]],
            ...$changes,
        ])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function updatePolicy(array $changes): void
    {
        $this->mutate('projects.updatePolicy', [
            'id' => $this->project->id, 'version' => $this->project->refresh()->version,
            'policyDefault' => 'opt-in', 'policyRegions' => [], 'reaskAfterRejectDays' => 182, ...$changes,
        ])->assertOk();
    }

    /** @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: bool} config, changes against the live version, whether it asks again */
    private function preview(): array
    {
        $preview = $this->postJson('/rq/subscribe', ['query' => 'projects.preview', 'args' => ['projectId' => $this->project->id]])->assertOk()->json('result');
        $this->assertSame([], $preview['problems']);

        return [$preview['config'], $preview['changes'], $preview['asksAgain']];
    }

    private function publish(): void
    {
        $this->mutate('projects.publish', ['id' => $this->project->id])->assertOk();
    }

    #[Test]
    public function publisher_restrictions_are_compiled_in_purpose_order_and_a_change_asks_again(): void
    {
        $this->publish();
        $this->saveTcf(['requireConsentPurposes' => [7, 2]]);

        [$config, $changes, $asksAgain] = $this->preview();
        $this->assertSame([2, 7], $config['tcf']['requireConsentPurposes']);
        $this->assertSame([['tcf-restrictions', '', '2, 7']], array_map(fn (array $change): array => [$change['type'], $change['from'], $change['to']], $changes));
        $this->assertTrue($asksAgain);

        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id, 'version' => $this->project->tcfSetting()->value('version'), 'enabled' => true,
            'vendors' => [8], 'publisherCountryCode' => 'AT', 'services' => [], 'requireConsentPurposes' => [1],
        ])->assertUnprocessable()->assertJsonValidationErrors('requireConsentPurposes.0');

        $this->saveTcf([]);
        $this->assertSame([2, 7], $this->project->tcfSetting()->firstOrFail()->require_consent_purposes, 'a save without them keeps them');
        $this->publish();
        $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get("p_{$this->project->key}.v2.js"))));
    }

    #[Test]
    public function the_re_ask_after_an_accept_is_six_to_thirteen_months_and_absent_until_set(): void
    {
        $this->assertArrayNotHasKey('reaskAfterAcceptDays', $this->preview()[0]['policy']);

        $this->updatePolicy(['reaskAfterAcceptDays' => 396]);
        $this->assertSame(396, $this->preview()[0]['policy']['reaskAfterAcceptDays']);

        $this->mutate('projects.updatePolicy', [
            'id' => $this->project->id, 'version' => $this->project->refresh()->version,
            'policyDefault' => 'opt-in', 'policyRegions' => [], 'reaskAfterRejectDays' => 182, 'reaskAfterAcceptDays' => 397,
        ])->assertUnprocessable()->assertJsonValidationErrors('reaskAfterAcceptDays');

        $this->updatePolicy([]);
        $this->assertSame(396, $this->project->refresh()->reask_after_accept_days, 'left out, it is kept');
        $this->updatePolicy(['reaskAfterAcceptDays' => null]);
        $this->assertArrayNotHasKey('reaskAfterAcceptDays', $this->preview()[0]['policy']);
    }

    #[Test]
    public function an_ad_service_can_run_governed_by_tcf_which_asks_again_and_moving_back_does_not(): void
    {
        $load = fn (string $load) => $this->mutate('services.update', [
            'id' => $this->ads->id, 'version' => $this->ads->refresh()->version, 'categoryId' => $this->ads->category_id,
            ...$this->ads->only(['name', 'vendor', 'description', 'hosts', 'cookies', 'storage']),
            'privacyPolicyUrl' => $this->ads->privacy_policy_url, 'consentMode' => ['ad_storage'], 'load' => $load,
        ])->assertOk()->assertJsonPath('result.load', $load);
        $summary = fn (array $changes): array => array_map(fn (array $change): array => [$change['type'], $change['key'], $change['asksAgain']], $changes);
        $this->publish();
        $load('tcf');

        [$config, $changes, $asksAgain] = $this->preview();
        $this->assertSame([755, 'tcf'], [$config['services'][0]['tcfVendor'], $config['services'][0]['load']]);
        $this->assertTrue($asksAgain);
        $this->assertSame([['service-changed', 'ads', true]], $summary($changes));

        // Back to category gating runs it less, so the choices visitors made still hold.
        $this->publish();
        $load('category');
        [$config, $changes, $asksAgain] = $this->preview();
        $this->assertArrayNotHasKey('load', $config['services'][0]);
        $this->assertFalse($asksAgain);
        $this->assertSame([['service-changed', 'ads', false]], $summary($changes));
        $load('tcf');

        // Without its vendor it cannot be governed by TCF.
        $this->saveTcf(['services' => [['id' => $this->ads->id, 'tcfVendor' => null]]]);
        $this->assertContains('projects.problems.tcfLoad', app(CompileProject::class)->execute($this->project->refresh())->problems);

        // Without TCF it waits for its category, as the schema asks.
        $this->saveTcf([], enabled: false);
        $compiled = app(CompileProject::class)->execute($this->project->refresh());
        $this->assertSame([], $compiled->problems);
        $this->assertFalse(isset($compiled->config->services[0]->load));
    }

    #[Test]
    public function advanced_consent_mode_needs_every_service_with_signals_to_be_a_google_tag(): void
    {
        $this->updatePolicy(['consentMode' => 'advanced']);
        $this->assertSame('advanced', $this->project->refresh()->consent_mode->value);
        $this->assertSame(['projects.problems.consentModeAdvanced'], app(CompileProject::class)->execute($this->project)->problems, 'ads is not from the catalogue');

        $this->ads->update(['catalog_key' => 'youtube']);
        $this->assertSame(['projects.problems.consentModeAdvanced'], app(CompileProject::class)->execute($this->project)->problems, 'YouTube is Google\'s but not marked a Google tag');

        $this->ads->update(['catalog_key' => 'google-ads']);
        [$config, $changes] = $this->preview();
        $this->assertSame('advanced', $config['consentMode']);
        $this->publish();
        $this->assertSame([], $this->schemaErrors('Config', $this->configIn((string) $this->disk->get("p_{$this->project->key}.v1.js"))));

        $this->updatePolicy(['consentMode' => 'basic']);
        [$config, $changes, $asksAgain] = $this->preview();
        $this->assertArrayNotHasKey('consentMode', $config);
        $this->assertSame([['consent-mode', 'advanced', 'basic']], array_map(fn (array $change): array => [$change['type'], $change['from'], $change['to']], $changes));
        $this->assertFalse($asksAgain);
    }

    /**
     * @return array<string, array{ClientRights}>
     */
    public static function rights(): array
    {
        return ['read-only' => [ClientRights::ReadOnly], 'approve' => [ClientRights::Approve], 'edit' => [ClientRights::Edit]];
    }

    #[Test]
    #[DataProvider('rights')]
    public function only_a_client_with_the_edit_right_changes_these_settings(ClientRights $rights): void
    {
        $this->project->client->update(['rights' => $rights]);
        $this->actingAs($this->clientPerson($this->project->client));
        $expected = $rights === ClientRights::Edit ? 200 : 403;

        $this->mutate('tcfSettings.update', [
            'projectId' => $this->project->id, 'version' => $this->project->tcfSetting()->value('version'), 'enabled' => true,
            'vendors' => [755], 'publisherCountryCode' => 'AT', 'services' => [], 'requireConsentPurposes' => [2], 'atps' => [],
        ])->assertStatus($expected);
        $this->mutate('projects.updatePolicy', [
            'id' => $this->project->id, 'version' => $this->project->refresh()->version, 'policyDefault' => 'opt-in', 'policyRegions' => [],
            'reaskAfterRejectDays' => 182, 'reaskAfterAcceptDays' => 200, 'consentMode' => 'advanced',
        ])->assertStatus($expected);

        $this->assertSame($rights === ClientRights::Edit ? [200, 'advanced'] : [null, 'basic'], [$this->project->refresh()->reask_after_accept_days, $this->project->consent_mode->value]);
    }

    #[Test]
    public function an_admin_of_another_team_changes_none_of_them(): void
    {
        $theirs = $this->projectFor(ClientRights::Edit, Team::factory()->create());

        $this->mutate('projects.updatePolicy', [
            'id' => $theirs->id, 'version' => 1, 'policyDefault' => 'opt-in', 'policyRegions' => [], 'reaskAfterRejectDays' => 182, 'consentMode' => 'advanced',
        ])->assertNotFound();
        $this->assertSame('basic', Project::query()->withoutTeamScope()->findOrFail($theirs->id)->consent_mode->value);
    }
}
