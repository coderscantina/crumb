<?php

declare(strict_types=1);

namespace Kit\Reactive\Registry;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Kit\Reactive\Contracts\Registry;

/**
 * Database-backed registry for hosts without Redis. Same semantics as the
 * Redis one, in five tables created by the app's migration:
 *
 *   reactive_computations   one row per computation, its hash as JSON
 *   reactive_subscriptions  one row per subscription, with its computation and user
 *   reactive_deps           (table, column, value) => computation key; column '' is table level
 *   reactive_locks          debounce markers and recompute locks, with a millisecond expiry
 *   reactive_mutation_ids   auto-increment rows; the newest id is the counter
 *
 * Computations and subscriptions carry an expiry that every recompute pushes
 * out together, as with the Redis TTLs. An expired row reads as missing and
 * `gc()` deletes it.
 *
 * The registry's own SQL runs with the connection's event dispatcher
 * detached, so the table tracker never counts these tables as something a
 * query read, and the change buffer never sees these writes as a commit.
 */
final class DatabaseRegistry implements Registry
{
    private const string COMPUTATIONS = 'reactive_computations';

    private const string SUBSCRIPTIONS = 'reactive_subscriptions';

    private const string DEPS = 'reactive_deps';

    private const string LOCKS = 'reactive_locks';

    private const string MUTATION_IDS = 'reactive_mutation_ids';

    public function __construct(
        private readonly Connection $connection,
        private readonly int $ttlSeconds,
        private readonly int $lockWaitMs = 5000,
    ) {}

    public function putComputation(Computation $computation): void
    {
        $this->quietly(function () use ($computation): void {
            $this->table(self::COMPUTATIONS)->upsert(
                ['key' => $computation->key, 'payload' => $this->encode($computation->toHash()), 'expires_at' => $this->expiry()],
                ['key'],
                ['payload', 'expires_at'],
            );
            $this->addDeps($computation);
        });
    }

    public function computation(string $key): ?Computation
    {
        $hash = $this->hash($key);

        return $hash === null || ! isset($hash['query']) ? null : Computation::fromHash($key, $hash);
    }

    public function computations(): array
    {
        return $this->quietly(fn (): array => $this->live(self::COMPUTATIONS)
            ->orderBy('key')
            ->get(['key', 'payload'])
            ->map(fn (object $row): Computation => Computation::fromHash((string) $row->key, $this->decode((string) $row->payload)))
            ->all());
    }

    public function updateComputation(string $key, string $hash, string $result, int $mutationId, ?LastRecompute $recompute = null): void
    {
        $this->merge($key, [
            ...($recompute?->toHash() ?? []),
            'result_hash' => $hash,
            'result' => $result,
            'last_mutation_id' => (string) $mutationId,
        ]);
    }

    public function touchComputation(string $key, int $mutationId, ?LastRecompute $recompute = null): void
    {
        $this->merge($key, [
            ...($recompute?->toHash() ?? []),
            'last_mutation_id' => (string) $mutationId,
        ]);
    }

    public function syncDeps(Computation $computation): void
    {
        $this->quietly(function () use ($computation): void {
            $this->table(self::DEPS)->where('computation_key', $computation->key)->delete();

            $stored = $this->hash($computation->key);

            if ($stored !== null) {
                $fresh = $computation->toHash();
                $this->table(self::COMPUTATIONS)->where('key', $computation->key)->update([
                    'payload' => $this->encode([...$stored, 'tables' => $fresh['tables'], 'deps' => $fresh['deps']]),
                ]);
            }

            $this->addDeps($computation);
        });
    }

    public function forgetComputation(string $key): void
    {
        // The lock is deliberately left alone: a recompute may hold it while
        // its last subscriber goes away, and only its owner releases it.
        $this->quietly(function () use ($key): void {
            $this->table(self::DEPS)->where('computation_key', $key)->delete();
            $this->table(self::SUBSCRIPTIONS)->where('computation_key', $key)->delete();
            $this->table(self::LOCKS)->where('key', $this->debounceKey($key))->delete();
            $this->table(self::COMPUTATIONS)->where('key', $key)->delete();
        });
    }

    public function subscribersOf(string $key): array
    {
        return $this->quietly(fn (): array => $this->strings(
            $this->live(self::SUBSCRIPTIONS)->where('computation_key', $key)->orderBy('id')->pluck('id')->all(),
        ));
    }

    public function put(Subscription $subscription): void
    {
        $this->quietly(fn () => $this->table(self::SUBSCRIPTIONS)->upsert(
            [
                'id' => $subscription->id,
                'computation_key' => $subscription->computationKey,
                'user_id' => $subscription->userId,
                'payload' => $this->encode($subscription->toHash()),
                'expires_at' => $this->expiry(),
            ],
            ['id'],
            ['computation_key', 'user_id', 'payload', 'expires_at'],
        ));
    }

    public function get(string $id): ?Subscription
    {
        $payload = $this->quietly(fn (): mixed => $this->live(self::SUBSCRIPTIONS)->where('id', $id)->value('payload'));

        return is_string($payload) ? Subscription::fromHash($id, $this->decode($payload)) : null;
    }

    public function delete(string $id): void
    {
        $this->quietly(function () use ($id): void {
            $computationKey = $this->table(self::SUBSCRIPTIONS)->where('id', $id)->value('computation_key');

            if (! is_string($computationKey)) {
                return;
            }

            $this->table(self::SUBSCRIPTIONS)->where('id', $id)->delete();

            if ($this->subscribersOf($computationKey) === []) {
                $this->forgetComputation($computationKey);
            }
        });
    }

    public function touch(string $id): void
    {
        $this->quietly(fn () => $this->table(self::SUBSCRIPTIONS)->where('id', $id)->update(['expires_at' => $this->expiry()]));
    }

    public function purgeUser(string $userId): void
    {
        foreach ($this->idsForUser($userId) as $id) {
            $this->delete($id);
        }
    }

    public function countForUser(string $userId): int
    {
        return $this->quietly(fn (): int => $this->live(self::SUBSCRIPTIONS)->where('user_id', $userId)->count());
    }

    public function idsForUser(string $userId): array
    {
        return $this->quietly(fn (): array => $this->strings(
            $this->live(self::SUBSCRIPTIONS)->where('user_id', $userId)->orderBy('id')->pluck('id')->all(),
        ));
    }

    public function keysForTable(string $table): array
    {
        return $this->quietly(fn (): array => $this->strings(
            $this->table(self::DEPS)->where('dep_table', $table)->where('dep_column', '')->distinct()->pluck('computation_key')->all(),
        ));
    }

    public function predicateKeys(string $table): array
    {
        return $this->quietly(fn (): array => $this->table(self::DEPS)
            ->where('dep_table', $table)
            ->where('dep_column', '!=', '')
            ->distinct()
            ->get(['dep_column', 'dep_value'])
            ->map(fn (object $row): string => "{$row->dep_column}:{$row->dep_value}")
            ->all());
    }

    public function keysForPredicate(string $table, string $column, string $value): array
    {
        return $this->quietly(fn (): array => $this->strings(
            $this->table(self::DEPS)
                ->where(['dep_table' => $table, 'dep_column' => $column, 'dep_value' => $value])
                ->distinct()
                ->pluck('computation_key')
                ->all(),
        ));
    }

    /**
     * One row per id. An auto-increment insert is atomic on every driver
     * without a transaction, and `gc()` drops every row but the newest.
     */
    public function nextMutationId(): int
    {
        return $this->quietly(fn (): int => (int) $this->table(self::MUTATION_IDS)->insertGetId([]));
    }

    public function currentMutationId(): int
    {
        return $this->quietly(fn (): int => (int) $this->table(self::MUTATION_IDS)->max('id'));
    }

    public function debounce(string $key, int $milliseconds): bool
    {
        return $this->acquire($this->debounceKey($key), '1', $milliseconds);
    }

    public function releaseDebounce(string $key): void
    {
        $this->quietly(fn () => $this->table(self::LOCKS)->where('key', $this->debounceKey($key))->delete());
    }

    public function withLock(string $key, callable $callback, ?int $waitMs = null): mixed
    {
        // As in the Redis registry: the owner is a token unique to this
        // caller, and a caller that loses the race runs nothing.
        $lock = "lock:{$key}";
        $token = bin2hex(random_bytes(16));
        $deadline = microtime(true) + ($waitMs ?? $this->lockWaitMs) / 1000;

        while (! $this->acquire($lock, $token, $this->lockWaitMs)) {
            if (microtime(true) >= $deadline) {
                return null;
            }

            usleep(5_000);
        }

        try {
            return $callback();
        } finally {
            $this->quietly(fn () => $this->table(self::LOCKS)->where(['key' => $lock, 'owner' => $token])->delete());
        }
    }

    public function gc(): int
    {
        return $this->quietly(function (): int {
            $now = time();
            $removed = $this->table(self::SUBSCRIPTIONS)->where('expires_at', '<=', $now)->delete();

            foreach ($this->table(self::COMPUTATIONS)->where('expires_at', '<=', $now)->pluck('key') as $key) {
                $this->forgetComputation((string) $key);
                $removed++;
            }

            // A subscription whose computation is gone can never be pushed again.
            $removed += $this->table(self::SUBSCRIPTIONS)
                ->whereNotIn('computation_key', $this->table(self::COMPUTATIONS)->select('key'))
                ->delete();

            $removed += $this->table(self::DEPS)
                ->whereNotIn('computation_key', $this->table(self::COMPUTATIONS)->select('key'))
                ->delete();

            // A computation nobody watches recomputes for nothing.
            $unwatched = $this->table(self::COMPUTATIONS)
                ->whereNotIn('key', $this->table(self::SUBSCRIPTIONS)->select('computation_key'))
                ->pluck('key');

            foreach ($unwatched as $key) {
                $this->forgetComputation((string) $key);
                $removed++;
            }

            $this->table(self::LOCKS)->where('expires_at', '<=', $this->nowMs())->delete();
            $this->table(self::MUTATION_IDS)->where('id', '<', $this->currentMutationId())->delete();

            return $removed;
        });
    }

    public function stats(): array
    {
        return $this->quietly(fn (): array => [
            'subscriptions' => $this->live(self::SUBSCRIPTIONS)->count(),
            'computations' => $this->live(self::COMPUTATIONS)->count(),
            'users' => $this->live(self::SUBSCRIPTIONS)->distinct()->count('user_id'),
        ]);
    }

    public function flush(): void
    {
        $this->quietly(function (): void {
            foreach ([self::DEPS, self::SUBSCRIPTIONS, self::COMPUTATIONS, self::LOCKS, self::MUTATION_IDS] as $table) {
                $this->table($table)->delete();
            }
        });
    }

    private function addDeps(Computation $computation): void
    {
        $rows = [];

        foreach ($computation->tableLevelTables() as $table) {
            $rows[] = ['computation_key' => $computation->key, 'dep_table' => $table, 'dep_column' => '', 'dep_value' => ''];
        }

        foreach ($computation->predicateDeps() as $dep) {
            $rows[] = [
                'computation_key' => $computation->key,
                'dep_table' => $dep->table,
                'dep_column' => (string) $dep->column,
                'dep_value' => (string) $dep->value,
            ];
        }

        if ($rows !== []) {
            $this->table(self::DEPS)->insertOrIgnore($rows);
        }
    }

    /**
     * Patch fields into a stored computation and push its expiry, and its
     * subscribers' expiry, out together.
     *
     * @param  array<string, string>  $fields
     */
    private function merge(string $key, array $fields): void
    {
        $this->quietly(function () use ($key, $fields): void {
            $stored = $this->hash($key);

            if ($stored === null) {
                return;
            }

            $expiry = $this->expiry();
            $this->table(self::COMPUTATIONS)->where('key', $key)->update([
                'payload' => $this->encode([...$stored, ...$fields]),
                'expires_at' => $expiry,
            ]);
            $this->table(self::SUBSCRIPTIONS)->where('computation_key', $key)->update(['expires_at' => $expiry]);
        });
    }

    /**
     * @return array<string, string>|null
     */
    private function hash(string $key): ?array
    {
        $payload = $this->quietly(fn (): mixed => $this->live(self::COMPUTATIONS)->where('key', $key)->value('payload'));

        return is_string($payload) ? $this->decode($payload) : null;
    }

    /**
     * Take a marker unless an unexpired one exists. The insert is the atomic
     * step: of two callers racing for the same key, the primary key lets
     * exactly one row in.
     */
    private function acquire(string $key, string $owner, int $milliseconds): bool
    {
        return $this->quietly(function () use ($key, $owner, $milliseconds): bool {
            $now = $this->nowMs();
            $this->table(self::LOCKS)->where('key', $key)->where('expires_at', '<=', $now)->delete();

            return $this->table(self::LOCKS)->insertOrIgnore([
                'key' => $key,
                'owner' => $owner,
                'expires_at' => $now + $milliseconds,
            ]) === 1;
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function quietly(callable $callback): mixed
    {
        $dispatcher = $this->connection->getEventDispatcher();
        $this->connection->unsetEventDispatcher();

        try {
            return $callback();
        } finally {
            if ($dispatcher !== null) {
                $this->connection->setEventDispatcher($dispatcher);
            }
        }
    }

    private function table(string $table): Builder
    {
        return $this->connection->table($table);
    }

    private function live(string $table): Builder
    {
        return $this->table($table)->where('expires_at', '>', time());
    }

    private function expiry(): int
    {
        return time() + $this->ttlSeconds;
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private function debounceKey(string $key): string
    {
        return "debounce:{$key}";
    }

    /**
     * @param  array<string, string>  $hash
     */
    private function encode(array $hash): string
    {
        return json_encode($hash, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, string>
     */
    private function decode(string $payload): array
    {
        /** @var array<string, string> $hash */
        $hash = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        return $hash;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function strings(array $values): array
    {
        return array_values(array_map(strval(...), $values));
    }
}
