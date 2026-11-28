<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Http\Controllers\Consent\RegionController;
use App\Services\Geo\RegionLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TinyMmdb;
use Tests\TestCase;

#[CoversClass(RegionController::class)]
#[CoversClass(RegionLookup::class)]
final class RegionTest extends TestCase
{
    private string $database;

    protected function setUp(): void
    {
        parent::setUp();

        // Shaped like DB-IP Lite: English subdivision names, no ISO codes.
        $this->database = tempnam(sys_get_temp_dir(), 'crumb-geo-').'.mmdb';
        TinyMmdb::write($this->database, [
            '8.8.8.0/24' => ['country' => ['iso_code' => 'US', 'is_in_european_union' => false], 'subdivisions' => [['names' => ['en' => 'California']]]],
            '23.45.0.0/16' => ['country' => ['iso_code' => 'US'], 'subdivisions' => [['names' => ['en' => 'District of Columbia']]]],
            '24.0.0.0/8' => ['country' => ['iso_code' => 'US']],
            '193.170.192.0/22' => ['country' => ['iso_code' => 'AT', 'is_in_european_union' => true], 'subdivisions' => [['names' => ['en' => 'Vienna']]]],
            '81.2.69.0/24' => ['country' => ['iso_code' => 'GB'], 'subdivisions' => [['names' => ['en' => 'England']]]],
            '2a02:8388::/32' => ['country' => ['iso_code' => 'AT']],
        ]);
        config(['crumb.geo.database' => $this->database]);
    }

    protected function tearDown(): void
    {
        @unlink($this->database);

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function addresses(): array
    {
        return [
            'a US state' => ['8.8.8.8', 'US-CA'],
            'the District of Columbia' => ['23.45.67.89', 'US-DC'],
            'the US without a state' => ['24.1.2.3', 'US'],
            'a country' => ['193.170.193.10', 'AT'],
            'the UK as its country' => ['81.2.69.142', 'GB'],
            'IPv6' => ['2a02:8388:1:2::3', 'AT'],
            'an address the database does not know' => ['10.0.0.1', null],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function it_answers_the_visitors_region_to_any_origin_without_a_cookie(string $address, ?string $region): void
    {
        $response = $this->call('GET', '/api/consent/region', server: ['REMOTE_ADDR' => $address, 'HTTP_ORIGIN' => 'https://shop.example'])
            ->assertOk()
            ->assertExactJson(['region' => $region])
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
    }

    #[Test]
    public function without_the_database_every_region_is_null(): void
    {
        config(['crumb.geo.database' => sys_get_temp_dir().'/crumb-geo-missing.mmdb']);

        $this->call('GET', '/api/consent/region', server: ['REMOTE_ADDR' => '8.8.8.8'])->assertOk()->assertExactJson(['region' => null]);
    }
}
