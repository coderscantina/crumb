<?php

declare(strict_types=1);

namespace Tests\Feature\ScannerInstallation;

use App\Models\ScannerInstallation;
use App\Models\User;
use App\Mutations\ScannerInstallation\RevokeScannerInstallation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(RevokeScannerInstallation::class)]
final class RevokeScannerInstallationTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function a_revoked_token_no_longer_opens_the_jobs_endpoint(): void
    {
        $this->createAndActAs(User::factory()->root()->create(), 'owner');
        [$installation, $token] = ScannerInstallation::issue('github');

        $this->mutate('scannerInstallations.revoke', ['id' => $installation->id])->assertOk();

        $this->withToken($token)->getJson('/api/scanner/jobs')->assertUnauthorized();
    }

    #[Test]
    public function an_owner_without_root_is_forbidden_and_the_token_keeps_working(): void
    {
        $this->createAndActAs(role: 'owner');
        [$installation, $token] = ScannerInstallation::issue('github');

        $this->mutate('scannerInstallations.revoke', ['id' => $installation->id])->assertForbidden();

        $this->withToken($token)->getJson('/api/scanner/jobs')->assertNoContent();
    }
}
