<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\ResolvePages;
use App\Enums\ClientRights;
use App\Models\Project;
use App\Models\ScanSettings;
use App\Mutations\Scan\UpdateBasicAuthScan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(UpdateBasicAuthScan::class)]
#[CoversClass(ResolvePages::class)]
final class UpdateBasicAuthScanTest extends TestCase
{
    use InteractsWithReactive;
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    /** Literal addresses: the outbound guard resolves names before it fetches. */
    private const string STAGING = self::SITE;

    private const string ELSEWHERE = '93.184.215.15';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePublishing();
        $this->createAndActAs(role: 'admin');
    }

    #[Test]
    public function the_credentials_are_stored_encrypted_and_only_the_user_name_comes_back(): void
    {
        $environment = $this->environment();

        $this->mutate('scans.updateBasicAuth', ['projectId' => $environment->id, 'username' => 'agency', 'password' => 's3cret'])
            ->assertOk()
            ->assertJsonPath('result.basicAuthUsername', 'agency')
            ->assertJsonMissing(['s3cret']);

        $stored = (string) DB::table('scan_settings')->where('project_id', $environment->id)->value('basic_auth');
        $this->assertStringNotContainsString('s3cret', $stored);
        $this->assertSame(['username' => 'agency', 'password' => 's3cret'], ScanSettings::for($environment)->basic_auth);

        $this->mutate('scans.updateBasicAuth', ['projectId' => $environment->id, 'username' => null, 'password' => null])
            ->assertOk()
            ->assertJsonPath('result.basicAuthUsername', null);
        $this->mutate('scans.updateBasicAuth', ['projectId' => $environment->parent_id, 'username' => 'agency', 'password' => 's3cret'])->assertUnprocessable();
    }

    #[Test]
    public function a_worker_gets_the_credentials_with_the_domains_they_belong_to(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        [, $token] = $this->installation();
        $environment = $this->environment();
        $this->mutate('scans.updateBasicAuth', ['projectId' => $environment->id, 'username' => 'agency', 'password' => 's3cret'])->assertOk();
        $this->scanOf($environment);

        $job = $this->withToken($token)->getJson('/api/scanner/jobs')->assertOk();

        $this->assertSame([], $this->schemaErrors('ScanJob', (string) $job->getContent()));
        $job->assertJsonPath('basicAuth', ['username' => 'agency', 'password' => 's3cret', 'domains' => [self::STAGING]]);
    }

    #[Test]
    public function sitemaps_are_fetched_with_the_credentials_on_the_environments_domains_only(): void
    {
        $environment = $this->environment();
        $this->mutate('scans.updateBasicAuth', ['projectId' => $environment->id, 'username' => 'agency', 'password' => 's3cret'])->assertOk();
        $site = 'https://'.self::STAGING;
        Http::fake([
            "{$site}/robots.txt" => Http::response('', 404),
            "{$site}/sitemap.xml" => Http::response('', 302, ['Location' => 'https://'.self::ELSEWHERE.'/sitemap.xml']),
            '*' => Http::response('', 404),
        ]);

        app(ResolvePages::class)->for($environment);

        Http::assertSent(fn (Request $request): bool => $request->url() === "{$site}/robots.txt" && $request->hasHeader('Authorization', 'Basic '.base64_encode('agency:s3cret')));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), self::ELSEWHERE) && ! $request->hasHeader('Authorization'));
    }

    private function environment(): Project
    {
        $production = $this->projectFor(ClientRights::Edit);
        $environment = Project::factory()->create(['team_id' => $production->team_id, 'client_id' => $production->client_id, 'domains' => [self::STAGING]]);
        $environment->parent_id = $production->id;
        $environment->environment = 'relaunch';
        $environment->save();

        return $environment;
    }
}
