<?php

declare(strict_types=1);

namespace Kit\Reactive\Contracts;

/**
 * The tenant a query computes in. Computations are shared between everyone
 * who asks the same question, so two tenants asking the same question must
 * never land on one computation: the partition is part of the computation's
 * key, stored with it, and restored around every recompute.
 *
 * The package default has no partitions. An app with tenants binds its own.
 */
interface Partition
{
    /** The partition the current request or job computes in; null for none. */
    public function current(): ?string;

    /**
     * Run the callback inside a stored partition, then restore the previous
     * one, whatever the callback did.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(?string $partition, callable $callback): mixed;
}
