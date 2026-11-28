<?php

declare(strict_types=1);

namespace Tests\Feature\ScannerInstallation;

use App\Models\ScannerInstallation;
use App\Models\User;
use App\Queries\ScannerInstallation\ListScannerInstallation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Scanner installations are install-wide and belong to root: an owner of a
 * team sees none of them.
 */
#[CoversClass(ListScannerInstallation::class)]
final class ListScannerInstallationTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    #[Test]
    public function root_sees_a_new_installation_pushed_without_its_secrets(): void
    {
        $root = $this->createAndActAs(User::factory()->root()->create(), 'owner');
        Reactive::fake();

        $this->actingAsSubscriber($root, 'scannerInstallations.list');

        ScannerInstallation::issue('github');

        Reactive::assertPushed('scannerInstallations.list', fn (mixed $result) => $result[0]['name'] === 'github'
            && ! array_key_exists('secret', $result[0]) && ! array_key_exists('tokenHash', $result[0]));
    }

    #[Test]
    public function an_owner_without_root_is_forbidden(): void
    {
        $this->createAndActAs(role: 'owner');

        $this->postJson('/rq/subscribe', ['query' => 'scannerInstallations.list'])->assertForbidden();
    }
}
