<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\HostingMode;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostingMode::class)]
final class HostingModeTest extends TestCase
{
    #[Test]
    public function unset_is_full_mode_and_an_unknown_name_refuses_to_boot(): void
    {
        $this->assertSame(HostingMode::Full, HostingMode::fromEnv(null));
        $this->assertSame(HostingMode::Full, HostingMode::fromEnv(''));
        $this->assertSame(HostingMode::Shared, HostingMode::fromEnv('shared'));

        $this->expectException(InvalidArgumentException::class);
        HostingMode::fromEnv('cpanel');
    }

    #[Test]
    public function shared_mode_keeps_everything_in_the_database_and_never_broadcasts(): void
    {
        $this->assertSame('database', HostingMode::Shared->store());
        $this->assertSame('database', HostingMode::Shared->registry());
        $this->assertSame('null', HostingMode::Shared->broadcaster(reverbConfigured: true));
    }

    /** Without a key the Reverb broadcaster cannot be built, and booting would fail. */
    #[Test]
    public function full_mode_uses_redis_and_reverb_only_once_reverb_has_a_key(): void
    {
        $this->assertSame('redis', HostingMode::Full->store());
        $this->assertSame('redis', HostingMode::Full->registry());
        $this->assertSame('reverb', HostingMode::Full->broadcaster(reverbConfigured: true));
        $this->assertSame('null', HostingMode::Full->broadcaster(reverbConfigured: false));
    }
}
