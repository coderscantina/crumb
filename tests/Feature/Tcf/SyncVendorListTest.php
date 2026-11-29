<?php

declare(strict_types=1);

namespace Tests\Feature\Tcf;

use App\Actions\Tcf\SyncVendorList;
use App\Console\Commands\TcfSyncCommand;
use App\Models\TcfVendorList;
use App\Support\LocaleSources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\SyncsVendorList;
use Tests\TestCase;

#[CoversClass(SyncVendorList::class)]
#[CoversClass(TcfSyncCommand::class)]
final class SyncVendorListTest extends TestCase
{
    use RefreshDatabase;
    use SyncsVendorList;

    #[Test]
    public function it_stores_the_vendor_list_and_the_translations_of_the_shipped_locales(): void
    {
        $this->enableTcf();
        $this->fakeIab();

        $this->artisan('tcf:sync')->expectsOutputToContain('Stored Global Vendor List version 172')->assertSuccessful();

        $list = TcfVendorList::latest();
        $this->assertSame([172, 5], [$list?->version, $list?->policy_version]);
        $this->assertSame([1, 2, 8, 21, 52, 755], array_keys($list->activeVendors()));
        $this->assertSame(['de'], array_keys($list->translations), 'English is the list itself');
        $this->assertSame('Informationen auf einem Gerät speichern und/oder abrufen', $list->translations['de']['purposes'][1]['name'] ?? null);
        $this->assertStringStartsWith('Diese Verarbeitungen', $list->translations['de']['standardTexts']['features'] ?? '');
        Http::assertSentCount($this->requestsPerSync());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::GVL_URL.'/vendor-list.json');
    }

    #[Test]
    public function it_asks_iab_again_only_once_the_cache_control_max_age_has_passed(): void
    {
        $this->enableTcf();
        $this->fakeIab(cacheControl: 'max-age=3600');

        $this->artisan('tcf:sync')->assertSuccessful();
        $this->artisan('tcf:sync')->expectsOutputToContain('unchanged at version 172')->assertSuccessful();
        Http::assertSentCount($this->requestsPerSync());

        $this->travel(61)->minutes();
        $this->artisan('tcf:sync')->assertSuccessful();
        Http::assertSentCount($this->requestsPerSync() + 1);
        $this->assertSame(1, TcfVendorList::query()->count(), 'the same version is not stored twice');
    }

    #[Test]
    public function a_newer_version_replaces_the_stored_one(): void
    {
        $this->syncVendorList();

        $this->travel(2)->hours();
        $this->fakeIab(['vendorListVersion' => 173]);
        app(SyncVendorList::class)->execute();

        $this->assertSame([173], TcfVendorList::query()->pluck('version')->all());
    }

    #[Test]
    public function without_a_cmp_id_it_never_calls_iab(): void
    {
        config(['crumb.tcf.cmp_id' => null]);
        Http::fake();

        $this->artisan('tcf:sync')->expectsOutputToContain('TCF is off')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, TcfVendorList::query()->count());
    }

    #[Test]
    public function a_list_of_the_wrong_shape_is_refused_and_the_stored_one_stays(): void
    {
        $this->syncVendorList();
        $this->travel(2)->hours();
        $this->fakeIab(['vendorListVersion' => 'latest']);

        $this->expectException(RuntimeException::class);
        try {
            app(SyncVendorList::class)->execute();
        } finally {
            $this->assertSame([172], TcfVendorList::query()->pluck('version')->all());
        }
    }

    /** The CMP list, the ad tech providers, the vendor list and one translation per shipped locale other than English. */
    private function requestsPerSync(): int
    {
        return 3 + count(array_diff(app(LocaleSources::class)->locales(), ['en']));
    }
}
