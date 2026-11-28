<?php

declare(strict_types=1);

namespace Tests\Feature\Scan;

use App\Console\Commands\ScannerInstallCommand;
use App\Console\Commands\ScannerRevokeCommand;
use App\Models\ScannerInstallation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ScannerInstallCommand::class)]
#[CoversClass(ScannerRevokeCommand::class)]
final class ScannerInstallCommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_printed_token_opens_the_jobs_endpoint_until_it_is_revoked(): void
    {
        Artisan::call('scanner:install', ['name' => 'github', '--json' => true]);
        $printed = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $installation = ScannerInstallation::query()->sole();
        $this->assertSame($printed['secret'], $installation->secret);
        // Only the hash of the token is kept.
        $this->assertSame(hash('sha256', $printed['token']), $installation->token_hash);
        $this->withToken($printed['token'])->getJson('/api/scanner/jobs')->assertNoContent();

        $this->artisan('scanner:install', ['name' => 'github'])->assertFailed();
        $this->artisan('scanner:revoke', ['name' => 'github'])->assertSuccessful();
        $this->withToken($printed['token'])->getJson('/api/scanner/jobs')->assertUnauthorized();
    }
}
