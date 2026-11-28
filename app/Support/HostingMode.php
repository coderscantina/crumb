<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * The one switch between the two ways crumb runs, `CRUMB_MODE`.
 *
 * Full mode is kit's stack: Redis for cache, queue, sessions and the
 * reactive registry, Horizon, Reverb, FrankenPHP and Octane. Shared-host
 * mode needs only PHP-FPM, MySQL or MariaDB and cron: everything Redis held
 * moves to the database, the client polls instead of listening on Reverb,
 * and `schedule:run` drains the queue once a minute.
 *
 * The mode only picks defaults. CACHE_STORE, QUEUE_CONNECTION,
 * SESSION_DRIVER, BROADCAST_CONNECTION and REACTIVE_REGISTRY still override
 * one piece each.
 */
enum HostingMode: string
{
    case Full = 'full';
    case Shared = 'shared';

    /**
     * The mode named by `CRUMB_MODE`, which config files read and pass in;
     * everything at runtime reads `current()`, which survives `config:cache`.
     * Unset means full mode, an unknown name refuses to boot.
     */
    public static function fromEnv(mixed $value): self
    {
        $name = is_string($value) && $value !== '' ? $value : self::Full->value;

        return self::tryFrom($name)
            ?? throw new InvalidArgumentException("CRUMB_MODE must be 'full' or 'shared', not '{$name}'.");
    }

    public static function current(): self
    {
        return self::from((string) config('kit.mode', self::Full->value));
    }

    public function isShared(): bool
    {
        return $this === self::Shared;
    }

    /** The cache store, queue connection and session driver. */
    public function store(): string
    {
        return $this->isShared() ? 'database' : 'redis';
    }

    /**
     * Reverb in full mode once it has a key; without one the broadcaster
     * cannot even be built, and the client polls as on a shared host.
     */
    public function broadcaster(bool $reverbConfigured): string
    {
        return ! $this->isShared() && $reverbConfigured ? 'reverb' : 'null';
    }

    public function registry(): string
    {
        return $this->isShared() ? 'database' : 'redis';
    }
}
