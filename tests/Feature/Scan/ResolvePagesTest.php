<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Actions\Scanning\ResolvePages;
use App\Enums\ClientRights;
use App\Models\ScanSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\Concerns\ScansProjects;
use Tests\TestCase;

#[CoversClass(ResolvePages::class)]
final class ResolvePagesTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;
    use ScansProjects;

    #[Test]
    public function sitemap_pages_come_first_then_the_start_urls_within_the_cap(): void
    {
        config(['scanner.max_pages' => 4]);
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        $site = 'https://'.self::SITE;
        Http::fake([
            "{$site}/robots.txt" => Http::response("User-agent: *\nSitemap: {$site}/index.xml\nSitemap: https://elsewhere.example/sitemap.xml\n"),
            "{$site}/index.xml" => Http::response("<?xml version=\"1.0\"?><sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\"><sitemap><loc>{$site}/pages.xml</loc></sitemap></sitemapindex>"),
            "{$site}/pages.xml" => Http::response("<?xml version=\"1.0\"?><urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\"><url><loc>{$site}/about</loc></url><url><loc>https://tracker.example/x</loc></url><url><loc>{$site}/</loc></url><url><loc>{$site}/shop</loc></url><url><loc>{$site}/blog</loc></url></urlset>"),
        ]);

        $pages = app(ResolvePages::class)->for($project);

        // Three sitemap pages fit beside the one start URL; the home page is
        // the start URL, so it is not counted twice.
        $this->assertSame(["{$site}/about", "{$site}/shop", "{$site}/blog", "{$site}/"], $pages);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'elsewhere.example'));
    }

    #[Test]
    public function without_a_sitemap_the_start_urls_set_on_the_project_are_the_pages(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => [self::SITE]]);
        ScanSettings::query()->create(['project_id' => $project->id, 'start_urls' => ['http://'.self::SITE.':8080/', 'http://'.self::SITE.':8080/cart'], 'weekly' => true]);
        Http::fake(['*' => Http::response('not found', 404)]);

        $this->assertSame(['http://'.self::SITE.':8080/', 'http://'.self::SITE.':8080/cart'], app(ResolvePages::class)->for($project));
    }

    #[Test]
    public function a_start_url_that_points_inside_the_network_is_never_fetched(): void
    {
        $this->createAndActAs(role: 'member');
        $project = $this->projectFor(ClientRights::ReadOnly);
        $project->update(['domains' => ['169.254.169.254']]);
        Http::fake();

        $this->assertSame(['https://169.254.169.254/'], app(ResolvePages::class)->for($project));
        Http::assertNothingSent();
    }
}
