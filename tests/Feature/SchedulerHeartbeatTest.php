<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The file the scheduler container's health check reads (deploy/aws/app.yaml). */
final class SchedulerHeartbeatTest extends TestCase
{
    #[Test]
    public function the_first_event_of_every_minute_touches_the_heartbeat(): void
    {
        $file = storage_path('framework/schedule-heartbeat');
        @unlink($file);

        $first = $this->app->make(Schedule::class)->events()[0] ?? null;
        $this->assertInstanceOf(Event::class, $first);
        $this->assertSame('heartbeat', $first->description);
        $this->assertSame('* * * * *', $first->expression);

        $first->run($this->app);

        $this->assertFileExists($file);
        $this->assertGreaterThan(time() - 5, filemtime($file));
        unlink($file);
    }
}
