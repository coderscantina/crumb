<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Consent\RollUpConsentRecords;
use App\Actions\Publishing\Publish;
use App\Actions\Scanning\FindingMatcher;
use App\Actions\Scanning\OpenCookieDatabase;
use App\Enums\ClientRights;
use App\Enums\FindingType;
use App\Enums\ScanDriver;
use App\Enums\ScanStatus;
use App\Models\Client;
use App\Models\InstallCheck;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Role;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Demo data on top of the dev seed, for screenshots and for timing the
 * statistics: three clients with six projects in different states (live,
 * waiting for approval, changed since the publish, scan violations, a
 * failed install check, a draft) and generated consent records.
 *
 *     php artisan db:seed --class=DemoSeeder
 *     DEMO_RECORDS=1000000 DEMO_DAYS=365 php artisan db:seed --class=DemoSeeder
 *
 * Never part of `db:seed` itself, and it refuses to run in production. The
 * records are made up: fixed seed, documentation networks, no real visitor.
 * Needs the runtime build (`bun run build`), because the projects are
 * published the way the admin publishes them. Running it again adds records
 * for the same projects.
 */
class DemoSeeder extends Seeder
{
    /**
     * Client, rights, then its projects: name, domain, locales, share of the
     * records, the share of visitors who accept everything, and the state
     * the dashboard should find it in.
     *
     * @var array<int, array{string, ClientRights, array<int, array{string, string, array<int, string>, float, float, string}>}>
     */
    private const array CLIENTS = [
        [DevSeeder::CLIENT, ClientRights::Approve, [
            ['Alpenrad Bikes', 'alpenrad.example', ['de', 'en', 'fr', 'it'], 0.38, 0.66, 'healthy'],
            ['Alpenrad Magazin', 'magazin.alpenrad.example', ['de', 'en'], 0.12, 0.74, 'approval'],
        ]],
        ['Nordlicht Outdoor', ClientRights::Edit, [
            ['Nordlicht Shop', 'nordlicht-outdoor.example', ['de', 'en', 'da', 'sv'], 0.27, 0.58, 'violations'],
            ['Nordlicht Blog', 'blog.nordlicht-outdoor.example', ['de', 'en'], 0.08, 0.71, 'changed'],
        ]],
        ['Praxis Dr. Sommer', ClientRights::ReadOnly, [
            ['Praxis Sommer', 'praxis-sommer.example', ['de'], 0.15, 0.49, 'install'],
            ['Sommer Kinderpraxis', 'kinder.praxis-sommer.example', ['de'], 0.0, 0.5, 'draft'],
        ]],
    ];

    /** Region, its share, and how much more or less often it accepts. */
    private const array REGIONS = [
        ['DE', 0.44, 0.95], ['AT', 0.14, 1.0], ['CH', 0.09, 1.02], ['FR', 0.06, 0.9], ['IT', 0.05, 1.08], ['NL', 0.04, 0.97],
        ['DK', 0.03, 1.05], ['SE', 0.03, 1.04], ['PL', 0.02, 1.1], ['ES', 0.02, 1.1], ['GB', 0.02, 1.05], ['US-CA', 0.02, 1.0],
        ['US-NY', 0.01, 1.0], ['BE', 0.01, 1.0], ['CZ', 0.01, 1.08], [null, 0.01, 1.0],
    ];

    /** Browser family, its share, how much more or less often it accepts, and its share of GPC signals. */
    private const array BROWSERS = [
        ['Chrome', 0.52, 1.06, 0.01], ['Safari', 0.24, 0.92, 0.02], ['Firefox', 0.09, 0.78, 0.22], ['Edge', 0.07, 1.04, 0.01],
        ['Samsung Internet', 0.05, 1.08, 0.0], ['Opera', 0.02, 0.95, 0.03], ['Other', 0.01, 0.7, 0.4],
    ];

    private const array CATEGORIES = ['analytics', 'functional', 'marketing'];

    /** What a scan finds on a site that waits for consent: everything after Accept all. */
    private const array CLEAN = [
        [FindingType::Cookie, '_ga', '.{domain}', false, true],
        [FindingType::Cookie, '_gid', '.{domain}', false, true],
        [FindingType::Request, 'www.googletagmanager.com', null, false, true],
    ];

    /** A Meta pixel pasted into the site without data-crumb: it runs before anyone chooses. */
    private const array LEAKS = [
        [FindingType::Cookie, '_fbp', '.{domain}', true, true],
        [FindingType::Request, 'connect.facebook.net', null, true, true],
    ];

    public function run(Publish $publish, RollUpConsentRecords $rollup, CurrentTeam $current): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seeder never runs in production.');
        }

        $team = Team::query()->where('name', DevSeeder::TEAM)->first()
            ?? throw new RuntimeException('Run `php artisan migrate:fresh --seed` first: the demo data builds on the dev seed.');
        $owner = User::query()->where('email', DevSeeder::email(Role::OWNER))->firstOrFail();
        $days = max(1, (int) (getenv('DEMO_DAYS') ?: 180));
        $records = max(0, (int) (getenv('DEMO_RECORDS') ?: 60_000));

        mt_srand(20_261_128);

        $projects = $current->run($team, fn (): array => $this->projects($team, $owner, $publish));

        foreach ($projects as [$project, $share, $acceptance]) {
            $this->records($project, (int) round($records * $share), $days, $acceptance);
        }

        $rollup->execute(CarbonImmutable::now());
    }

    /**
     * @return array<int, array{Project, float, float}> the project, its share of the records and its acceptance
     */
    private function projects(Team $team, User $owner, Publish $publish): array
    {
        $projects = [];

        foreach (self::CLIENTS as $index => [$name, $rights, $sites]) {
            $client = Client::query()->firstOrCreate(['name' => $name], ['rights' => $rights]);
            $this->person($team, $client, $index);

            foreach ($sites as [$title, $domain, $locales, $share, $acceptance, $state]) {
                $project = Project::query()->where('name', $title)->first();

                if ($project === null) {
                    $project = Project::query()->create([
                        'client_id' => $client->id,
                        'name' => $title,
                        'domains' => [$domain],
                        'default_locale' => $locales[0],
                        'locales' => $locales,
                        'privacy_policy_url' => "https://{$domain}/datenschutz",
                        'imprint_url' => "https://{$domain}/impressum",
                    ]);
                    $this->state($project->setRelation('client', $client), $state, $owner, $publish);
                }

                $projects[] = [$project, $share, $acceptance];
            }
        }

        return $projects;
    }

    /** One person per client besides the dev seed's, so every client has a login: `client-2@crumb.test`. */
    private function person(Team $team, Client $client, int $index): void
    {
        if ($index === 0) {
            return;
        }

        $user = User::query()->firstOrNew(['email' => 'client-'.($index + 1).'@crumb.test']);
        $user->name = "{$client->name} (client)";
        $user->password ??= DevSeeder::PASSWORD;
        $user->current_team_id = $team->id;
        $user->email_verified_at ??= now();
        $user->save();

        Membership::query()->withoutTeamScope()->updateOrCreate(
            ['team_id' => $team->id, 'user_id' => $user->id],
            ['role_id' => Role::byKey(Role::CLIENT)->id, 'client_id' => $client->id],
        );
    }

    private function state(Project $project, string $state, User $owner, Publish $publish): void
    {
        if ($state === 'draft') {
            return;
        }

        // A client that approves gets its first publish through one of its
        // own people here, so it goes live at once.
        $publication = $publish->request($project, $owner);
        if ($publication->config_version === null) {
            $publication = $publish->approve($publication, $owner);
        }
        $this->backdate($publication, $published = now()->subDays(mt_rand(20, 60)));
        // The project was set up before it went live, not today.
        $project->newQuery()->whereKey($project->id)->toBase()->update(['created_at' => $published->copy()->subDays(3), 'updated_at' => $published->copy()->subDay()]);
        $project->categories()->toBase()->update(['updated_at' => $published->copy()->subDay()]);

        $domain = $project->domains[0];
        $this->installCheck($project, $state === 'install' ? InstallCheck::MISSING : InstallCheck::FOUND);

        if ($state === 'healthy') {
            $this->scan($project, now()->subDays(7)->subHours(20), self::CLEAN);
            $this->scan($project, now()->subHours(20), self::CLEAN);
        } elseif ($state === 'approval') {
            $this->scan($project, now()->subDays(3), self::CLEAN);
            // A request with nothing a visitor would notice goes live at once (0003).
            $project->update(['texts' => [$project->default_locale => ['banner.title' => "Cookies bei {$project->name}"]]]);
            $this->backdate($publish->request($project, $owner), now()->subHours(26));
        } elseif ($state === 'violations') {
            // Clean a week ago, then a marketing tag that runs before consent.
            $this->scan($project, now()->subDays(9), self::CLEAN);
            $this->scan($project, now()->subDays(2), [...self::CLEAN, ...self::LEAKS]);
        } elseif ($state === 'changed') {
            $this->scan($project, now()->subDays(31), self::CLEAN);
            $project->update(['imprint_url' => "https://{$domain}/kontakt"]);
        }
    }

    private function backdate(Publication $publication, Carbon $at): void
    {
        $publication->created_at = $at;
        $publication->published_at = $publication->published_at === null ? null : $at;
        $publication->decided_at = $publication->decided_at === null ? null : $at;
        $publication->save();
    }

    private function installCheck(Project $project, string $status): void
    {
        InstallCheck::query()->create([
            'project_id' => $project->id,
            'results' => [['domain' => $project->domains[0], 'status' => $status]],
            'checked_at' => now()->subDays(1),
        ]);
    }

    /**
     * A finished scan with its finding rows. The violation count is what the
     * matcher makes of those rows, as when a real result is stored, so the
     * history and the findings always agree.
     *
     * @param  array<int, array{FindingType, string, string|null, bool, bool}>  $findings  type, name, scope, before consent, after consent
     */
    private function scan(Project $project, Carbon $at, array $findings): void
    {
        $domain = $project->domains[0];
        $pages = ["https://{$domain}/", "https://{$domain}/kontakt", "https://{$domain}/datenschutz"];
        $scan = Scan::query()->create([
            'project_id' => $project->id,
            'driver' => ScanDriver::configured(),
            'trigger' => Scan::SCHEDULE,
            'status' => ScanStatus::Done,
            'pages' => $pages,
            'claimed_at' => $at,
            'finished_at' => $at,
        ]);
        $matcher = FindingMatcher::for($project);
        $ocd = app(OpenCookieDatabase::class);
        $violations = 0;

        foreach ($findings as [$type, $name, $scope, $before, $after]) {
            $finding = new ScanFinding([
                'scan_id' => $scan->id,
                'type' => $type,
                'name' => $name,
                'scope' => $scope === null ? null : str_replace('{domain}', $domain, $scope),
                'before_consent' => $before,
                'after_consent' => $after,
                'pages' => $pages,
                'details' => $type === FindingType::Cookie ? ['path' => '/', 'lifetime' => 34_560_000, 'httpOnly' => false, 'secure' => true, 'sameSite' => 'Lax'] : [],
                'ocd' => $type === FindingType::Request ? null : $ocd->lookup($name),
            ]);
            $finding->team_id = $project->team_id;
            $finding->save();
            $violations += $matcher->isViolation($finding) ? 1 : 0;
        }

        $scan->violations = $violations;
        $scan->created_at = $at;
        $scan->save();
    }

    /**
     * Consent records for a project over the last days: more on weekdays,
     * slowly growing, written like the endpoint writes them.
     */
    private function records(Project $project, int $count, int $days, float $acceptance): void
    {
        if ($count === 0) {
            return;
        }

        $today = CarbonImmutable::now()->startOfDay();
        $secondsToday = max(1, CarbonImmutable::now()->diffInSeconds($today, true) - 1);
        $weights = [];

        for ($ago = $days - 1; $ago >= 0; $ago--) {
            $day = $today->subDays($ago);
            $weights[$ago] = ($day->isWeekend() ? 0.62 : 1.0) * (1.0 - 0.45 * $ago / $days) * (0.85 + mt_rand(0, 30) / 100);
        }
        $total = array_sum($weights);
        $batch = [];

        foreach ($weights as $ago => $weight) {
            $start = $today->subDays($ago);
            $seconds = $ago === 0 ? (int) $secondsToday : 86_399;

            for ($left = (int) round($count * $weight / $total); $left > 0; $left--) {
                [$region, , $regionFactor] = self::pick(self::REGIONS);
                [$browser, , $browserFactor, $gpcShare] = self::pick(self::BROWSERS);
                $optOut = is_string($region) && str_starts_with($region, 'US');
                $gpc = mt_rand(0, 9999) < $gpcShare * 10_000 * ($optOut ? 2 : 1);

                $batch[] = [
                    'id' => (string) Str::ulid(),
                    'team_id' => $project->team_id,
                    'project_id' => $project->id,
                    'consent_id' => (string) Str::uuid(),
                    'config_version' => 1,
                    'choices' => json_encode($this->choices(min(0.97, $acceptance * $regionFactor * $browserFactor * ($gpc ? 0.3 : 1))), JSON_THROW_ON_ERROR),
                    'mode' => $optOut ? 'opt-out' : 'opt-in',
                    'region' => $region,
                    'gpc' => $gpc,
                    'tc_string' => null,
                    'ip' => '203.0.113.0',
                    'browser' => $browser,
                    'created_at' => $start->addSeconds(mt_rand(0, $seconds)),
                ];

                if (count($batch) === 1000) {
                    DB::table('consent_records')->insert($batch);
                    $batch = [];
                }
            }
        }

        DB::table('consent_records')->insert($batch);
    }

    /**
     * Accept everything with the given probability; of the rest two thirds
     * reject everything and a third choose per category.
     *
     * @return array<string, bool>
     */
    private function choices(float $acceptance): array
    {
        $roll = mt_rand(0, 9999) / 10_000;

        return match (true) {
            $roll < $acceptance => array_fill_keys(self::CATEGORIES, true),
            $roll < $acceptance + (1 - $acceptance) * 0.68 => array_fill_keys(self::CATEGORIES, false),
            default => ['analytics' => mt_rand(0, 99) < 55, 'functional' => true, 'marketing' => false],
        };
    }

    /**
     * @template T of array
     *
     * @param  array<int, T>  $options  each with its share at index 1
     * @return T
     */
    private static function pick(array $options): array
    {
        $roll = mt_rand(0, 9999) / 10_000;

        foreach ($options as $option) {
            $roll -= $option[1];
            if ($roll < 0) {
                return $option;
            }
        }

        return $options[0];
    }
}
