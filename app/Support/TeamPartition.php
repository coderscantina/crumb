<?php

declare(strict_types=1);

namespace App\Support;

use Kit\Reactive\Contracts\Partition;

/** The reactive layer's partition is the team: no computation is shared across teams. */
final class TeamPartition implements Partition
{
    public function __construct(
        private readonly CurrentTeam $team,
    ) {}

    public function current(): ?string
    {
        return $this->team->id();
    }

    public function run(?string $partition, callable $callback): mixed
    {
        return $this->team->run($partition, $callback);
    }
}
