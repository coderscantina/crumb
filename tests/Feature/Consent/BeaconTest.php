<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Actions\Consent\RecordConsent;
use App\Console\Commands\PruneDatabaseCacheCommand;
use App\Enums\PublicationStatus;
use App\Http\Controllers\Consent\BeaconController;
use App\Models\ConsentRecord;
use App\Models\Publication;
use App\Models\Team;
use App\Support\IpNetwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\RecordsConsent;
use Tests\TestCase;

#[CoversClass(BeaconController::class)]
#[CoversClass(RecordConsent::class)]
#[CoversClass(IpNetwork::class)]
#[CoversClass(PruneDatabaseCacheCommand::class)]
final class BeaconTest extends TestCase
{
    use RecordsConsent;
    use RefreshDatabase;

    #[Test]
    public function a_beacon_becomes_a_record_with_the_network_and_browser_family_and_no_cookie(): void
    {
        $this->travelTo('2026-11-28 10:15:00');
        $project = $this->publishedProject();

        // The admin's session cookie rides along when a visitor is also signed
        // in; the endpoint must neither read nor refresh it.
        $response = $this->sendBeacon($this->beaconFor($project, ['consentId' => '3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c']), server: ['HTTP_COOKIE' => 'crumb_session=abc; XSRF-TOKEN=def'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->assertSame([], $response->headers->getCookies());
        $this->assertFalse($response->headers->has('Set-Cookie'));

        $record = ConsentRecord::query()->withoutTeamScope()->sole();
        $this->assertSame([
            'team_id' => $project->team_id,
            'project_id' => $project->id,
            'consent_id' => '3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c',
            'config_version' => 1,
            'choices' => ['analytics' => true, 'functional' => false, 'marketing' => false],
            'mode' => 'opt-in',
            'region' => 'AT',
            'gpc' => false,
            'tc_string' => null,
            'ip' => '203.0.113.0',
            'browser' => 'Chrome',
            'created_at' => '2026-11-28 10:15:00',
        ], [
            ...$record->only(['team_id', 'project_id', 'consent_id', 'config_version', 'choices']),
            'mode' => $record->mode->value,
            ...$record->only(['region', 'gpc', 'tc_string', 'ip', 'browser']),
            'created_at' => $record->created_at->toDateTimeString(),
        ]);
    }

    #[Test]
    public function an_additional_consent_string_is_recorded_beside_the_tc_string(): void
    {
        $project = $this->publishedProject();

        $this->sendBeacon($this->beaconFor($project, ['tcString' => 'CQAbc_-1.IAAA', 'acString' => '2~70.89~dv.108']))->assertNoContent();

        $record = ConsentRecord::query()->withoutTeamScope()->sole();
        $this->assertSame(['CQAbc_-1.IAAA', '2~70.89~dv.108'], [$record->tc_string, $record->ac_string]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function addresses(): array
    {
        return [
            'IPv4 to /24' => ['198.51.100.234', '198.51.100.0'],
            'IPv6 to /48' => ['2001:db8:abcd:12:3456:789a:bcde:f012', '2001:db8:abcd::'],
            'IPv4-mapped IPv6 as IPv4' => ['::ffff:198.51.100.234', '198.51.100.0'],
            '6to4 to its IPv4 /24' => ['2002:cb00:714d::1', '2002:cb00:7100::'],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function the_address_is_cut_to_its_network_before_it_is_stored(string $address, string $network): void
    {
        $this->sendBeacon($this->beaconFor($this->publishedProject()), $address)->assertNoContent();

        $this->assertSame($network, ConsentRecord::query()->withoutTeamScope()->sole()->ip);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'not JSON' => ['project=abc'],
            'a JSON list' => ['[]'],
            'a raw IP field' => ['{"ip":"203.0.113.7"}'],
            'too large' => [str_repeat(' ', RecordConsent::MAX_BYTES + 1).'{}'],
        ];
    }

    #[Test]
    #[DataProvider('invalidBodies')]
    public function a_body_that_is_not_a_beacon_is_refused(string $body): void
    {
        $this->publishedProject();

        $this->sendBeacon($body)->assertStatus(422);

        $this->assertSame(0, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function every_invalid_fixture_beacon_is_refused(): void
    {
        $project = $this->publishedProject();

        foreach (glob(base_path('packages/fixtures/invalid/Beacon/*.json')) ?: [] as $file) {
            $beacon = [...json_decode((string) file_get_contents($file), true, 8, JSON_THROW_ON_ERROR), 'project' => $project->key, 'version' => 1];
            $this->sendBeacon($beacon)->assertStatus(422);
        }

        $this->assertSame(0, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function a_beacon_for_an_unknown_project_or_an_unpublished_version_is_refused(): void
    {
        $project = $this->publishedProject();
        $pending = new Publication(['project_id' => $project->id, 'status' => PublicationStatus::Pending, 'config' => (object) [], 'locales' => (object) [], 'scope' => ['categories' => ['necessary', 'analytics']]]);
        $pending->team_id = $project->team_id;
        $pending->config_version = 2;
        $pending->save();

        $this->sendBeacon($this->beaconFor($project, ['project' => 'nosuchproject']))->assertNotFound();
        $this->sendBeacon($this->beaconFor($project, ['version' => 2]))->assertNotFound();
        $this->sendBeacon($this->beaconFor($project, ['version' => 9]))->assertNotFound();

        $this->assertSame(0, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function choices_must_answer_exactly_the_categories_the_version_asked_about(): void
    {
        $project = $this->publishedProject();

        $this->sendBeacon($this->beaconFor($project, ['choices' => ['analytics' => true, 'functional' => false, 'marketing' => false, 'necessary' => true]]))->assertStatus(422);
        $this->sendBeacon($this->beaconFor($project, ['choices' => ['statistics' => true]]))->assertStatus(422);
        $this->sendBeacon($this->beaconFor($project, ['choices' => []]))->assertStatus(422);
        // A partial set would count as accepting everything asked.
        $this->sendBeacon($this->beaconFor($project, ['choices' => ['analytics' => true]]))->assertStatus(422);
        $this->sendBeacon(str_replace('"choices":[]', '"choices":{}', (string) json_encode($this->beaconFor($project, ['choices' => []]))))->assertStatus(422);
        $this->sendBeacon($this->beaconFor($project, ['choices' => ['marketing' => false, 'analytics' => true, 'functional' => true]]))->assertNoContent();

        $this->assertSame(1, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function services_accepted_on_their_own_are_stored_only_where_their_category_was_not_accepted(): void
    {
        $project = $this->publishedProject();
        Publication::query()->withoutTeamScope()->where('project_id', $project->id)->update(['scope' => [
            'categories' => ['analytics', 'functional', 'marketing', 'necessary'],
            'services' => ['ga4' => 'analytics', 'maps' => 'functional', 'session' => 'necessary', 'youtube' => 'functional'],
        ]]);

        $this->sendBeacon($this->beaconFor($project, ['services' => ['youtube']]))->assertNoContent();
        $this->sendBeacon($this->beaconFor($project))->assertNoContent();
        foreach ([['ga4'], ['session'], ['vimeo'], ['youtube', 'ga4']] as $services) {
            $this->sendBeacon($this->beaconFor($project, ['services' => $services]))->assertStatus(422);
        }

        // Another service alone is another choice, not a repeat of the first beacon.
        $this->sendBeacon($this->beaconFor($project, ['services' => ['maps']]))->assertNoContent();

        $this->assertSame([['youtube'], null, ['maps']], ConsentRecord::query()->withoutTeamScope()->orderBy('id')->get()->pluck('services')->all());
    }

    #[Test]
    public function a_beacon_sent_again_within_a_day_is_answered_as_recorded_and_stored_once(): void
    {
        $this->travelTo('2026-11-28 10:00:00');
        $project = $this->publishedProject(versions: 2);
        $beacon = $this->beaconFor($project);

        $this->sendBeacon($beacon)->assertNoContent();
        $this->sendBeacon($beacon)->assertNoContent();
        $this->sendBeacon(['choices' => ['analytics' => false, 'functional' => false, 'marketing' => false]] + $beacon)->assertNoContent();
        $this->sendBeacon(['version' => 2] + $beacon)->assertNoContent();
        $this->sendBeacon(['gpc' => true] + $beacon)->assertNoContent();

        $this->travel(1)->days();
        $this->sendBeacon($beacon)->assertNoContent();

        $this->assertSame(5, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function going_back_to_an_earlier_choice_within_a_day_is_recorded(): void
    {
        $project = $this->publishedProject();
        $accepted = $this->beaconFor($project);
        $rejected = ['choices' => ['analytics' => false, 'functional' => false, 'marketing' => false]] + $accepted;

        foreach ([$rejected, $accepted, $rejected] as $beacon) {
            $this->sendBeacon($beacon)->assertNoContent();
        }

        $this->assertSame(3, ConsentRecord::query()->withoutTeamScope()->count());
    }

    #[Test]
    public function the_variant_is_stored_only_for_a_version_that_ran_an_experiment(): void
    {
        $project = $this->publishedProject(versions: 2);
        Publication::query()->withoutTeamScope()->where('project_id', $project->id)->where('config_version', 2)->update(['experiment_id' => '01jdx7q3m4n5p6r7s8t9v0w1x2']);

        $this->sendBeacon($this->beaconFor($project, ['version' => 2, 'variant' => 'b']))->assertNoContent();
        $this->sendBeacon($this->beaconFor($project, ['version' => 2]))->assertNoContent();
        $this->sendBeacon($this->beaconFor($project, ['variant' => 'a']))->assertStatus(422);

        $this->assertSame(['b', null], ConsentRecord::query()->withoutTeamScope()->orderBy('id')->pluck('variant')->all());
    }

    #[Test]
    public function the_rate_limit_counts_per_project_and_per_minute(): void
    {
        config(['crumb.consent.rate_limit' => 2]);
        $this->travelTo('2026-11-28 10:00:00');
        $team = Team::factory()->create();
        $busy = $this->publishedProject($team);
        $quiet = $this->publishedProject($team);

        $this->sendBeacon($this->beaconFor($busy))->assertNoContent();
        $this->sendBeacon($this->beaconFor($busy))->assertNoContent();
        $this->sendBeacon($this->beaconFor($busy))->assertTooManyRequests();
        $this->sendBeacon($this->beaconFor($quiet))->assertNoContent();

        $this->travel(61)->seconds();
        $this->sendBeacon($this->beaconFor($busy))->assertNoContent();

        $this->assertSame(3, ConsentRecord::query()->withoutTeamScope()->where('project_id', $busy->id)->count());
    }

    #[Test]
    public function the_network_limit_counts_per_network_project_and_minute(): void
    {
        config(['crumb.consent.network_rate_limit' => 2]);
        $this->travelTo('2026-11-28 10:00:00');
        $project = $this->publishedProject();
        $other = $this->publishedProject();

        $this->sendBeacon($this->beaconFor($project), '203.0.113.7')->assertNoContent();
        $this->travelTo('2026-11-28 10:00:59');
        $this->sendBeacon($this->beaconFor($project), '203.0.113.200')->assertNoContent();
        $this->sendBeacon($this->beaconFor($project), '203.0.113.9')->assertTooManyRequests();
        $this->sendBeacon($this->beaconFor($project), '198.51.100.1')->assertNoContent();
        $this->sendBeacon($this->beaconFor($other), '203.0.113.7')->assertNoContent();

        $this->sendBeacon($this->beaconFor($project), '2001:db8:abcd:1::1')->assertNoContent();
        $this->sendBeacon($this->beaconFor($project), '2001:db8:abcd:2::1')->assertNoContent();
        $this->sendBeacon($this->beaconFor($project), '2001:db8:abcd:3::1')->assertTooManyRequests();

        $this->travelTo('2026-11-28 10:01:00');
        $this->sendBeacon($this->beaconFor($project), '203.0.113.7')->assertNoContent();

        $this->assertSame(6, ConsentRecord::query()->withoutTeamScope()->where('project_id', $project->id)->count());
    }

    #[Test]
    public function the_network_limit_works_on_the_shared_hosts_database_cache(): void
    {
        config(['cache.default' => 'database', 'crumb.consent.network_rate_limit' => 1]);
        $this->travelTo('2026-11-28 10:00:30');
        $project = $this->publishedProject();

        $this->sendBeacon($this->beaconFor($project))->assertNoContent();
        $this->sendBeacon($this->beaconFor($project))->assertTooManyRequests();
        $this->sendBeacon($this->beaconFor($project), '198.51.100.1')->assertNoContent();
        $this->assertSame(2, DB::table('cache')->count());

        // A returning network takes over its expired row.
        $this->travelTo('2026-11-28 10:01:30');
        $this->sendBeacon($this->beaconFor($project))->assertNoContent();
        $this->assertSame(2, DB::table('cache')->count());

        // The hourly prune deletes the row of the network that never came back.
        $this->artisan('cache:prune-database')->expectsOutputToContain('Deleted 1 expired cache row(s)')->assertSuccessful();
        $this->assertSame(1, DB::table('cache')->count());
    }

    #[Test]
    public function the_network_limit_defaults_to_sixty_a_minute(): void
    {
        $this->assertSame(60, config('crumb.consent.network_rate_limit'));
    }

    #[Test]
    public function a_record_is_never_changed_or_deleted_through_the_model(): void
    {
        $this->sendBeacon($this->beaconFor($this->publishedProject()))->assertNoContent();
        $record = ConsentRecord::query()->withoutTeamScope()->sole();

        $this->expectExceptionMessage('append-only');
        $record->region = 'DE';
        $record->save();
    }
}
