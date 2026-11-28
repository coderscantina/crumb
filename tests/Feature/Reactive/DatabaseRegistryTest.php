<?php

declare(strict_types=1);

namespace Tests\Feature\Reactive;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Contracts\Registry;
use Kit\Reactive\Dep;
use Kit\Reactive\Facades\Reactive;
use Kit\Reactive\Invalidation\ChangeBuffer;
use Kit\Reactive\Registry\Computation;
use Kit\Reactive\Registry\DatabaseRegistry;
use Kit\Reactive\Registry\Subscription;
use Kit\Reactive\Testing\InteractsWithReactive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Reactive\ReactiveFixtures;
use Tests\TestCase;

/**
 * The registry shared-host mode runs on. Runs on whatever connection the
 * suite uses, so the MySQL gate job covers it on MySQL too.
 */
#[CoversClass(DatabaseRegistry::class)]
final class DatabaseRegistryTest extends TestCase
{
    use InteractsWithReactive;
    use RefreshDatabase;

    private DatabaseRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();

        config(['reactive.registry' => 'database']);
        app()->forgetInstance(Registry::class);
        app()->forgetInstance(ChangeBuffer::class);
        app(ChangeBuffer::class)->setBaseTransactionLevel(DB::transactionLevel());

        $registry = app(Registry::class);
        $this->assertInstanceOf(DatabaseRegistry::class, $registry);
        $this->registry = $registry;
    }

    #[Test]
    public function it_stores_the_computation_its_watchers_and_the_dep_sets(): void
    {
        $this->registry->putComputation($this->computation('c1', ['notes', 'users'], [Dep::eq('notes', 'owner_id', 'u1')]));
        $this->registry->put($this->subscription('s1', 'c1', 'u1'));

        $stored = $this->registry->computation('c1');
        $this->assertNotNull($stored);
        $this->assertSame(['ownerId' => 'u1'], $stored->args);
        $this->assertSame([['title' => 'first']], $stored->decodedResult());
        $this->assertSame('c1', $this->registry->get('s1')?->computationKey);
        $this->assertSame(['s1'], $this->registry->subscribersOf('c1'));
        $this->assertSame(['s1'], $this->registry->idsForUser('u1'));

        $this->assertSame(['c1'], $this->registry->keysForTable('users'));
        $this->assertSame([], $this->registry->keysForTable('notes'));
        $this->assertSame(['c1'], $this->registry->keysForPredicate('notes', 'owner_id', 'u1'));
        $this->assertSame(['owner_id:u1'], $this->registry->predicateKeys('notes'));
    }

    #[Test]
    public function the_last_subscriber_out_drops_the_computation_and_its_deps(): void
    {
        $this->registry->putComputation($this->computation('c1', ['notes'], []));
        $this->registry->put($this->subscription('s1', 'c1', 'u1'));
        $this->registry->put($this->subscription('s2', 'c1', 'u2'));

        $this->assertSame(['subscriptions' => 2, 'computations' => 1, 'users' => 2], $this->registry->stats());

        $this->registry->delete('s1');
        $this->assertNotNull($this->registry->computation('c1'));

        $this->registry->purgeUser('u2');
        $this->assertNull($this->registry->computation('c1'));
        $this->assertSame([], $this->registry->keysForTable('notes'));
    }

    #[Test]
    public function an_update_merges_into_the_stored_hash_and_pushes_the_whole_group_out(): void
    {
        $this->registry->putComputation($this->computation('c1', ['notes'], []));
        $this->registry->put($this->subscription('s1', 'c1', 'u1'));
        DB::table('reactive_computations')->update(['expires_at' => time() + 10]);
        DB::table('reactive_subscriptions')->update(['expires_at' => time() + 10]);

        $this->registry->updateComputation('c1', 'h2', '[{"title":"second"}]', 7);

        $stored = $this->registry->computation('c1');
        $this->assertSame('h2', $stored?->resultHash);
        $this->assertSame(7, $stored->lastMutationId);
        $this->assertSame('notes.list', $stored->query, 'the fields not patched survive');
        $this->assertGreaterThan(time() + 3500, DB::table('reactive_computations')->value('expires_at'));
        $this->assertGreaterThan(time() + 3500, DB::table('reactive_subscriptions')->value('expires_at'));
    }

    #[Test]
    public function an_expired_row_reads_as_missing_and_gc_removes_it_with_what_hangs_off_it(): void
    {
        $this->registry->putComputation($this->computation('c1', ['notes'], [Dep::eq('notes', 'x', '1')]));
        $this->registry->put($this->subscription('s1', 'c1', 'u1'));
        DB::table('reactive_computations')->update(['expires_at' => time() - 1]);

        $this->assertNull($this->registry->computation('c1'));
        $this->assertGreaterThanOrEqual(1, $this->registry->gc());
        $this->assertSame([], $this->registry->keysForPredicate('notes', 'x', '1'));
        $this->assertNull($this->registry->get('s1'));

        $this->registry->putComputation($this->computation('c2', ['notes'], []));
        $this->assertSame(1, $this->registry->gc(), 'a computation nobody watches is work nobody reads');
        $this->assertNull($this->registry->computation('c2'));
    }

    #[Test]
    public function the_counter_is_monotonic_across_gc_and_debounce_is_exclusive(): void
    {
        $this->assertSame(0, $this->registry->currentMutationId());
        $first = $this->registry->nextMutationId();
        $second = $this->registry->nextMutationId();
        $this->assertSame($first + 1, $second);

        $this->registry->gc();
        $this->assertSame($second, $this->registry->currentMutationId());
        $this->assertSame($second + 1, $this->registry->nextMutationId());

        $this->assertTrue($this->registry->debounce('c1', 200));
        $this->assertFalse($this->registry->debounce('c1', 200));
        $this->registry->releaseDebounce('c1');
        $this->assertTrue($this->registry->debounce('c1', 200));
    }

    #[Test]
    public function a_caller_that_cannot_take_the_lock_runs_nothing_and_leaves_the_owner_alone(): void
    {
        $registry = new DatabaseRegistry(DB::connection(), 3600, 50);
        DB::table('reactive_locks')->insert(['key' => 'lock:c1', 'owner' => 'another-worker', 'expires_at' => (int) (microtime(true) * 1000) + 60_000]);

        $ran = false;
        $result = $registry->withLock('c1', function () use (&$ran): string {
            $ran = true;

            return 'pushed';
        });

        $this->assertNull($result);
        $this->assertFalse($ran);
        $this->assertSame('another-worker', DB::table('reactive_locks')->where('key', 'lock:c1')->value('owner'));

        $this->assertSame('ran', $this->registry->withLock('c2', fn (): string => 'ran'));
        $this->assertSame(0, DB::table('reactive_locks')->where('key', 'lock:c2')->count(), 'the owner releases its lock');
    }

    #[Test]
    public function a_subscription_and_a_mutation_run_end_to_end_without_the_registry_reading_as_a_dependency(): void
    {
        ReactiveFixtures::install();
        Reactive::fake();
        $user = $this->createAndActAs(role: 'member');

        $subscription = $this->actingAsSubscriber($user, 'notes.list', ['ownerId' => $user->id]);
        $this->assertSame(['notes'], Reactive::fake()->computation($subscription)->tables);

        $this->mutate('notes.create', ['title' => 'hello'])->assertOk();

        Reactive::assertPushed('notes.list', fn (mixed $result) => $result[0]['title'] === 'hello');
        $this->assertSame(1, DB::table('reactive_subscriptions')->where('user_id', $user->id)->count());
    }

    /**
     * @param  array<int, string>  $tables
     * @param  array<int, Dep>  $deps
     */
    private function computation(string $key, array $tables, array $deps): Computation
    {
        return new Computation(
            key: $key,
            query: 'notes.list',
            args: ['ownerId' => 'u1'],
            resultHash: 'h1',
            result: '[{"title":"first"}]',
            lastMutationId: 0,
            createdAt: time(),
            tables: $tables,
            deps: $deps,
        );
    }

    private function subscription(string $id, string $computationKey, string $userId): Subscription
    {
        return new Subscription($id, $computationKey, 'notes.list', ['ownerId' => 'u1'], $userId, time());
    }
}
