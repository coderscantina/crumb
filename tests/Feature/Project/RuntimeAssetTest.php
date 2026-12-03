<?php

declare(strict_types=1);

namespace Tests\Feature\Project;

use App\Http\Controllers\Projects\RuntimeAssetController;
use App\Support\RuntimeBuild;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

#[CoversClass(RuntimeAssetController::class)]
#[CoversClass(RuntimeBuild::class)]
final class RuntimeAssetTest extends TestCase
{
    use PublishesProjects;
    use RefreshDatabase;

    #[Test]
    public function the_preview_gets_the_runtime_build_and_nothing_else_from_its_directory(): void
    {
        $this->fakePublishing();
        $this->createAndActAs(role: 'member');

        $this->get('/api/runtime/loader.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
        $this->get('/api/runtime/crumb-ui.0123456789.js')->assertOk();
        $this->get('/api/runtime/button.js')->assertOk()->assertContent((string) file_get_contents(base_path('tests/Fixtures/runtime/crumb-button.0123456789.js')));
        $this->get('/api/runtime/manifest.json')->assertNotFound();
        $this->get('/api/runtime/other.js')->assertNotFound();

        $this->createAndActAs(role: 'member')->memberships()->delete();
        $this->get('/api/runtime/loader.js')->assertForbidden();
    }
}
