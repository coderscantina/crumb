<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Actions\Tcf\SyncVendorList;
use App\Models\TcfVendorList;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TCF with a test CMP ID and the fixture Global Vendor List
 * (packages/fixtures/tcf), synced through the real sync against a faked
 * IAB, never the live one. IAB's CMP list and Google's ad tech providers
 * are trimmed from the real ones of 2026-11-26 and 2026-11-12
 * (tests/Fixtures/tcf).
 */
trait SyncsVendorList
{
    /** A test ID that is not in IAB's CMP list (docs/tcf.md): the hosted instance has no IAB registration yet. */
    protected const int TEST_CMP_ID = 4095;

    protected const string GVL_URL = 'https://gvl.iab.test/v3';

    protected const string CMP_LIST_URL = 'https://cmp-list.iab.test/v2/cmp-list.json';

    protected const string ATP_URL = 'https://atp.google.test/additional-consent-providers.csv';

    /** A look a TCF project may publish with: a modal and the settings button (0023). */
    protected const array TCF_THEME = ['layout' => 'modal', 'position' => 'center', 'tokens' => [], 'css' => '', 'settingsButton' => 'bottom-left'];

    protected function enableTcf(): void
    {
        config([
            'crumb.tcf.cmp_id' => self::TEST_CMP_ID,
            'crumb.tcf.cmp_version' => 1,
            'crumb.tcf.gvl_url' => self::GVL_URL,
            'crumb.tcf.cmp_list_url' => self::CMP_LIST_URL,
            'crumb.tcf.atp_url' => self::ATP_URL,
        ]);
    }

    /**
     * IAB as a fake, replacing an earlier fake: the fixture lists, with
     * `$changes` merged into vendor-list.json.
     *
     * @param  array<string, mixed>  $changes
     */
    protected function fakeIab(array $changes = [], string $cacheControl = 'public, max-age=3600'): void
    {
        $list = [...$this->fixtureGvl('vendor-list.json'), ...$changes];
        Http::swap(new Factory);
        Http::fake([
            self::GVL_URL.'/vendor-list.json' => Http::response($list, 200, ['Cache-Control' => $cacheControl]),
            self::GVL_URL.'/purposes-de.json' => Http::response($this->fixtureGvl('purposes-de.json')),
            self::CMP_LIST_URL => Http::response((string) file_get_contents(base_path('tests/Fixtures/tcf/cmp-list.json')), 200, ['Cache-Control' => 'max-age=604800']),
            self::ATP_URL => Http::response((string) file_get_contents(base_path('tests/Fixtures/tcf/additional-consent-providers.csv')), 200, ['Cache-Control' => 'max-age=604800']),
            '*' => Http::response('', 404),
        ]);
    }

    protected function syncVendorList(): TcfVendorList
    {
        $this->enableTcf();
        $this->fakeIab();

        return app(SyncVendorList::class)->execute() ?? throw new RuntimeException('nothing synced');
    }

    /**
     * @return array<string, mixed>
     */
    protected function fixtureGvl(string $file): array
    {
        return json_decode((string) file_get_contents(base_path("packages/fixtures/tcf/{$file}")), true, 512, JSON_THROW_ON_ERROR);
    }
}
