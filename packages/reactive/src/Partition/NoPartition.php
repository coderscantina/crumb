<?php

declare(strict_types=1);

namespace Kit\Reactive\Partition;

use Kit\Reactive\Contracts\Partition;

/** One partition for everything: the package default for a single-tenant app. */
final class NoPartition implements Partition
{
    public function current(): ?string
    {
        return null;
    }

    public function run(?string $partition, callable $callback): mixed
    {
        return $callback();
    }
}
