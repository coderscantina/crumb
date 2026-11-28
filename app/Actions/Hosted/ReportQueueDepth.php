<?php

declare(strict_types=1);

namespace App\Actions\Hosted;

use Illuminate\Support\Facades\Queue;

/**
 * Writes how many jobs wait on each queue as one line of CloudWatch's
 * embedded metric format per queue. On ECS the line reaches CloudWatch Logs
 * through the scheduler's stdout and becomes the metric Crumb/QueueDepth the
 * queue alarm watches (deploy/aws/app.yaml), with no AWS call from the app.
 * Scheduled every minute on hosted crumb.
 */
final class ReportQueueDepth
{
    /** @param resource|null $stream */
    public function __construct(private $stream = null) {}

    public function __invoke(): void
    {
        $stream = $this->stream ?? STDOUT;

        foreach (['default', (string) config('reactive.queue', 'reactive')] as $queue) {
            $line = [
                '_aws' => [
                    'Timestamp' => (int) (microtime(true) * 1000),
                    'CloudWatchMetrics' => [[
                        'Namespace' => 'Crumb',
                        'Dimensions' => [['Queue']],
                        'Metrics' => [['Name' => 'QueueDepth', 'Unit' => 'Count']],
                    ]],
                ],
                'Queue' => $queue,
                'QueueDepth' => Queue::size($queue),
            ];

            fwrite($stream, json_encode($line, JSON_THROW_ON_ERROR)."\n");
        }
    }
}
