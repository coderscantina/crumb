<?php

declare(strict_types=1);

namespace Tests\Feature\ScannerInstallation;

use App\Models\ScannerInstallation;
use App\Models\User;
use App\Mutations\ScannerInstallation\CreateScannerInstallation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(CreateScannerInstallation::class)]
final class CreateScannerInstallationTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function the_answer_carries_what_the_worker_runs_with_and_only_the_token_hash_is_kept(): void
    {
        config(['app.url' => 'https://crumb.example.com/']);
        $this->createAndActAs(User::factory()->root()->create(), 'owner');

        $result = $this->mutate('scannerInstallations.create', ['name' => 'github'])->assertOk()->json('result');

        $installation = ScannerInstallation::query()->sole();
        $this->assertSame('https://crumb.example.com', $result['url']);
        $this->assertSame($installation->secret, $result['secret']);
        $this->assertSame(hash('sha256', $result['token']), $installation->token_hash);
        $this->assertSame('github', $result['installation']['name']);
        $this->withToken($result['token'])->getJson('/api/scanner/jobs')->assertNoContent();
    }

    #[Test]
    public function a_name_in_use_is_refused(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');
        ScannerInstallation::issue('github');

        $this->mutate('scannerInstallations.create', ['name' => 'github'])->assertUnprocessable();

        $this->assertDatabaseCount('scanner_installations', 1);
    }

    #[Test]
    public function an_owner_without_root_is_forbidden_and_writes_nothing(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->mutate('scannerInstallations.create', ['name' => 'github'])->assertForbidden();

        $this->assertDatabaseCount('scanner_installations', 0);
    }
}
