<?php

declare(strict_types=1);

namespace App\Enums;

enum ScanStatus: string
{
    /** Waiting for a driver to claim it. */
    case Queued = 'queued';

    /** Claimed by a worker or the Cloudflare job; its pages are fixed. */
    case Running = 'running';

    /** A verified result arrived and its findings are stored. */
    case Done = 'done';

    /** No page could be scanned, or the driver gave up. */
    case Failed = 'failed';

    public function isOpen(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }
}
