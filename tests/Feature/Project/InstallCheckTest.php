<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Actions\Projects\CheckInstallProject;
use App\Enums\ClientRights;
use App\Http\Controllers\Projects\CheckInstallProjectController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(CheckInstallProjectController::class)]
#[CoversClass(CheckInstallProject::class)]
final class InstallCheckTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function each_domain_is_found_missing_or_unreachable(): void
    {
        $this->fakePublishing();
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        // Public addresses as IP literals: nothing to resolve in a test.
        $project->update(['domains' => ['93.184.215.14', '93.184.215.15', '93.184.215.16']]);
        Http::fake([
            'https://93.184.215.14/' => Http::response('', 301, ['Location' => '/de/']),
            'https://93.184.215.14/de/' => Http::response("<html><head><script src=\"https://cdn.crumb.test/crumb/p_{$project->key}.js\"></script></head></html>"),
            'https://93.184.215.15/' => Http::response('<html><head><script src="https://cdn.crumb.test/crumb/p_someoneelse.js"></script></head></html>'),
            'https://93.184.215.16/' => Http::response('down', 503),
        ]);

        $this->postJson("/api/projects/{$project->id}/install-check")
            ->assertOk()
            ->assertJsonPath('installCheck.domains', [
                ['domain' => '93.184.215.14', 'status' => 'found'],
                ['domain' => '93.184.215.15', 'status' => 'missing'],
                ['domain' => '93.184.215.16', 'status' => 'unreachable'],
            ]);
    }

    #[Test]
    public function a_domain_that_points_inside_the_network_is_never_requested(): void
    {
        $this->fakePublishing();
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => ['127.0.0.1', '169.254.169.254']]);
        Http::fake(['*' => Http::response('', 301, ['Location' => 'http://169.254.169.254/'])]);

        $this->postJson("/api/projects/{$project->id}/install-check")
            ->assertOk()
            ->assertJsonPath('installCheck.domains.0.status', 'unreachable')
            ->assertJsonPath('installCheck.domains.1.status', 'unreachable');

        Http::assertNotSent(fn (Request $request): bool => true);
    }

    #[Test]
    public function the_pointer_is_recognised_however_the_tag_is_written(): void
    {
        $this->assertTrue(CheckInstallProject::embeds("<script defer src='//cdn.example/p_abc123.js?x=1'></script>", 'abc123'));
        $this->assertTrue(CheckInstallProject::embeds('<SCRIPT SRC=/crumb/p_abc123.js></SCRIPT>', 'abc123'));
        $this->assertFalse(CheckInstallProject::embeds('<script src="/crumb/p_abc123.v4.js"></script>', 'abc123'));
        $this->assertFalse(CheckInstallProject::embeds('<a href="/crumb/p_abc123.js">', 'abc123'));
    }
}
