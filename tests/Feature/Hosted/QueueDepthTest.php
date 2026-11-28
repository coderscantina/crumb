<?php

declare(strict_types=1);

namespace Tests\Feature\Hosted;

use App\Actions\Hosted\ReportQueueDepth;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The queue alarm's metric: one embedded-metric-format line per queue. */
#[CoversClass(ReportQueueDepth::class)]
final class QueueDepthTest extends TestCase
{
    #[Test]
    public function each_queue_becomes_one_crumb_queue_depth_line(): void
    {
        Queue::shouldReceive('size')->with('default')->andReturn(7);
        Queue::shouldReceive('size')->with('reactive')->andReturn(0);
        $stream = fopen('php://memory', 'w+');
        $this->assertIsResource($stream);

        (new ReportQueueDepth($stream))();

        rewind($stream);
        $lines = array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), array_filter(explode("\n", (string) stream_get_contents($stream))));
        $this->assertSame([['default', 7], ['reactive', 0]], array_map(fn (array $line): array => [$line['Queue'], $line['QueueDepth']], $lines));
        $this->assertSame(
            [['Namespace' => 'Crumb', 'Dimensions' => [['Queue']], 'Metrics' => [['Name' => 'QueueDepth', 'Unit' => 'Count']]]],
            $lines[0]['_aws']['CloudWatchMetrics'],
        );
        $this->assertIsInt($lines[0]['_aws']['Timestamp']);
    }
}
