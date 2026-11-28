<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The team a request or job acts in. Read by the team scope, by can() when no
 * scope is given, and by the reactive layer as its partition.
 *
 * In a request it is the signed-in user's current team, resolved once per
 * user. A queued job gets the team that dispatched it, and a recompute the
 * team its computation belongs to; both go through run(), which wins over the
 * signed-in user and restores what was there before. Scoped to the request
 * or job, so nothing leaks into the next one under Octane or a worker.
 */
final class CurrentTeam
{
    /** @var list<string|null> explicit teams, innermost last */
    private array $stack = [];

    /** @var array<int, int> job => stack depth before it entered */
    private array $jobs = [];

    private ?string $resolvedFor = null;

    private ?string $resolved = null;

    public function id(): ?string
    {
        if ($this->stack !== []) {
            return $this->stack[array_key_last($this->stack)];
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        if ($this->resolvedFor !== $user->id) {
            $this->resolved = $user->currentTeamId();
            $this->resolvedFor = $user->id;
        }

        return $this->resolved;
    }

    public function team(): ?Team
    {
        $id = $this->id();

        return $id === null ? null : Team::query()->find($id);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(Team|string|null $team, callable $callback): mixed
    {
        $this->enter($team);

        try {
            return $callback();
        } finally {
            $this->leave();
        }
    }

    /**
     * Act in the team a queued job was dispatched from. On the sync queue the
     * job runs inside the dispatching request, so leaving restores exactly
     * what was there before, once, however many completion events fire.
     */
    public function enterJob(int $job, ?string $team): void
    {
        $this->jobs[$job] = count($this->stack);
        $this->stack[] = $team;
    }

    public function leaveJob(int $job): void
    {
        if (! isset($this->jobs[$job])) {
            return;
        }

        $this->stack = array_slice($this->stack, 0, $this->jobs[$job]);
        unset($this->jobs[$job]);
    }

    private function enter(Team|string|null $team): void
    {
        $this->stack[] = $team instanceof Team ? $team->id : $team;
    }

    private function leave(): void
    {
        array_pop($this->stack);
    }

    /** Resolve the signed-in user's team again, after it changed. */
    public function forget(): void
    {
        $this->resolvedFor = null;
        $this->resolved = null;
    }
}
