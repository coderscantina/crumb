<?php

declare(strict_types=1);

namespace Tests\Feature\Install;

use App\Actions\Install\CompleteInstall;
use App\Actions\Install\InstallRefused;
use App\Models\User;
use App\Support\EnvFile;
use App\Support\InstallState;
use Dotenv\Dotenv;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(CompleteInstall::class)]
#[CoversClass(EnvFile::class)]
final class CompleteInstallTest extends TestCase
{
    use RefreshDatabase;

    private string $envDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->envDirectory = storage_path('app/testing/install-'.bin2hex(random_bytes(4)));
        mkdir($this->envDirectory, 0755, true);
        $this->app->useEnvironmentPath($this->envDirectory);
        (new Filesystem)->delete(app(InstallState::class)->path());
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->envDirectory);

        parent::tearDown();
    }

    #[Test]
    public function the_first_account_is_a_verified_root_owner_and_env_reads_back_as_typed(): void
    {
        config(['app.version' => '2026.11.28-abc1234']);
        // What a person may type into a password field.
        $password = 'pa"ss\\word $APP_KEY ${DB_HOST} # not a comment \'';

        $user = app(CompleteInstall::class)->execute(
            ['name' => 'Agency Owner', 'email' => 'owner@agency.test', 'password' => 'install-check-1'],
            ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_HOST' => 'localhost', 'DB_PASSWORD' => $password],
        );

        $this->assertTrue($user->is_root);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('owner', $user->memberships()->withoutTeamScope()->sole()->role->key);
        $this->assertSame('2026.11.28-abc1234', app(InstallState::class)->recordedVersion());

        $env = Dotenv::parse((string) file_get_contents($this->envDirectory.'/.env'));
        $this->assertSame($password, $env['DB_PASSWORD']);
        $this->assertSame('localhost', $env['DB_HOST']);
        $this->assertSame('640', decoct(fileperms($this->envDirectory.'/.env') & 0777));
    }

    #[Test]
    public function a_database_with_accounts_is_refused_and_nothing_is_written(): void
    {
        User::factory()->create();

        try {
            app(CompleteInstall::class)->execute(['name' => 'A', 'email' => 'a@agency.test', 'password' => 'install-check-1'], ['APP_KEY' => 'k']);
            $this->fail('The install ran over an existing one.');
        } catch (InstallRefused) {
        }

        $this->assertFileDoesNotExist($this->envDirectory.'/.env');
        $this->assertFalse(app(InstallState::class)->exists());
        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function a_value_with_a_line_break_is_refused_before_the_account_is_kept(): void
    {
        $this->expectException(InvalidArgumentException::class);

        try {
            app(CompleteInstall::class)->execute(
                ['name' => 'A', 'email' => 'a@agency.test', 'password' => 'install-check-1'],
                ['DB_PASSWORD' => "secret\nAPP_DEBUG=true"],
            );
        } finally {
            $this->assertFileDoesNotExist($this->envDirectory.'/.env');
            $this->assertSame(0, User::query()->count());
            $this->assertFalse(app(InstallState::class)->exists());
        }
    }
}
