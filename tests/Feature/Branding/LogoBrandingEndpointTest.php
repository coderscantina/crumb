<?php

declare(strict_types=1);

namespace Tests\Feature\Branding;

use App\Actions\Brandings\SetBrandingLogo;
use App\Http\Controllers\Brandings\LogoBrandingController;
use App\Models\Attachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(LogoBrandingController::class)]
#[CoversClass(SetBrandingLogo::class)]
final class LogoBrandingEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('kit.attachments.disk'));
    }

    #[Test]
    public function an_admin_uploads_a_logo_that_a_signed_url_serves_without_a_session(): void
    {
        $this->createAndActAs(role: 'admin');

        $url = $this->post('/api/brandings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 200, 80)], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('logoUrl');

        $this->assertIsString($url);
        $this->assertStringContainsString('signature=', $url);

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(strtok($url, '?'))->assertForbidden();
    }

    #[Test]
    public function a_new_logo_replaces_the_old_one_and_removing_it_deletes_the_file(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->post('/api/brandings/logo', ['logo' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertOk();
        $this->post('/api/brandings/logo', ['logo' => UploadedFile::fake()->image('b.webp')], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, Attachment::query()->count());

        $this->deleteJson('/api/brandings/logo')->assertOk()->assertJsonPath('logoUrl', null);
        $this->assertSame(0, Attachment::query()->count());
    }

    #[Test]
    public function svg_oversized_and_huge_images_are_refused(): void
    {
        $this->createAndActAs(role: 'owner');

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/api/brandings/logo', ['logo' => $svg], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/brandings/logo', ['logo' => UploadedFile::fake()->image('big.png')->size(600)], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/brandings/logo', ['logo' => UploadedFile::fake()->image('wide.png', 4000, 100)], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame(0, Attachment::query()->count());
    }

    #[Test]
    public function a_member_cannot_upload_a_logo(): void
    {
        $this->createAndActAs(role: 'member');

        $this->post('/api/brandings/logo', ['logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])->assertForbidden();

        $this->assertDatabaseCount('brandings', 0);
    }
}
