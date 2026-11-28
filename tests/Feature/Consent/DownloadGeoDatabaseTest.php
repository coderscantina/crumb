<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Console\Commands\DownloadGeoDatabaseCommand;
use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TinyMmdb;
use Tests\TestCase;

#[CoversClass(DownloadGeoDatabaseCommand::class)]
final class DownloadGeoDatabaseTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->directory = sys_get_temp_dir().'/crumb-geo-'.bin2hex(random_bytes(4));
        config(['crumb.geo.database' => $this->directory.'/dbip-city-lite.mmdb']);
        $this->travelTo('2026-12-02 04:00:00');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        @rmdir($this->directory);

        parent::tearDown();
    }

    private function gzippedDatabase(string $country): string
    {
        $path = tempnam(sys_get_temp_dir(), 'crumb-mmdb-');
        TinyMmdb::write($path, ['1.1.1.0/24' => ['country' => ['iso_code' => $country]]]);
        $gzip = (string) gzencode((string) file_get_contents($path));
        unlink($path);

        return $gzip;
    }

    #[Test]
    public function it_takes_last_months_file_until_this_months_is_out(): void
    {
        Http::fake([
            'download.db-ip.com/free/dbip-city-lite-2026-12.mmdb.gz' => Http::response('', 404),
            'download.db-ip.com/free/dbip-city-lite-2026-11.mmdb.gz' => Http::response($this->gzippedDatabase('AU')),
        ]);

        $this->artisan('geo:download')->assertSuccessful();

        $reader = new Reader($this->directory.'/dbip-city-lite.mmdb');
        $this->assertSame(['country' => ['iso_code' => 'AU']], $reader->get('1.1.1.1'));
        $reader->close();
        $this->assertSame(['dbip-city-lite.mmdb'], array_map(basename(...), glob($this->directory.'/*') ?: []));
    }

    #[Test]
    public function a_broken_download_keeps_the_file_in_use(): void
    {
        mkdir($this->directory);
        file_put_contents($this->directory.'/dbip-city-lite.mmdb', 'the old file');
        Http::fake(['download.db-ip.com/*' => Http::response((string) gzencode('not a database'))]);

        $this->artisan('geo:download', ['--month' => '2026-12'])->assertFailed();

        $this->assertSame('the old file', file_get_contents($this->directory.'/dbip-city-lite.mmdb'));
        $this->assertSame(['dbip-city-lite.mmdb'], array_map(basename(...), glob($this->directory.'/*') ?: []));
    }
}
