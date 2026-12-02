<?php

declare(strict_types=1);

namespace Tests\Feature\Consent;

use App\Actions\Consent\RecordConsent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\Concerns\PublishesProjects;
use Tests\TestCase;

/**
 * The endpoint checks `$defs/Beacon` by hand. Every fixture beacon, every
 * invalid one and a set of near misses must get the same verdict from the
 * hand check as from the schema in docs/contracts/schema.v1.json.
 */
#[CoversClass(RecordConsent::class)]
final class BeaconShapeTest extends TestCase
{
    use PublishesProjects;

    private const string VALID = '{"project":"fxshop","version":3,"consentId":"3f2b8c1e-7a4d-4e9b-9c2a-5d6e7f8a9b0c","choices":{"analytics":true,"marketing":false},"mode":"opt-in","region":"AT","gpc":false,"tcString":null}';

    /**
     * @return array<string, array{string}>
     */
    public static function beacons(): array
    {
        $cases = [];
        foreach ([...glob(dirname(__DIR__, 3).'/packages/fixtures/beacons/*.json') ?: [], ...glob(dirname(__DIR__, 3).'/packages/fixtures/invalid/Beacon/*.json') ?: []] as $file) {
            $cases[basename(dirname($file)).'/'.basename($file)] = [(string) file_get_contents($file)];
        }

        $variants = [
            'valid' => [],
            'opt-out in a US state with GPC' => ['mode' => 'opt-out', 'region' => 'US-CA', 'gpc' => true],
            'the EEA group' => ['region' => 'EEA'],
            'no region' => ['region' => null],
            'a TC string' => ['tcString' => 'CQAbc_-1.IAAA'],
            'no choices' => ['choices' => new stdClass],
            'a custom category' => ['choices' => ['newsletter-2' => true]],
            'version 0' => ['version' => 0],
            'version as a string' => ['version' => '3'],
            'version as a fraction' => ['version' => 3.5],
            'an uppercase consent ID' => ['consentId' => '3F2B8C1E-7A4D-4E9B-9C2A-5D6E7F8A9B0C'],
            'choices as a list' => ['choices' => []],
            'a choice that is not a boolean' => ['choices' => ['analytics' => 1]],
            'a category key with capitals' => ['choices' => ['Analytics' => true]],
            'an unknown mode' => ['mode' => 'notice-only'],
            'a lowercase region' => ['region' => 'at'],
            'a region group that is not one' => ['region' => 'EUROPE'],
            'GPC as a string' => ['gpc' => 'false'],
            'a TC string with an empty segment' => ['tcString' => 'CQ..IA'],
            'a project key with capitals' => ['project' => 'FxShop'],
            'a project key that is too short' => ['project' => 'abc'],
            'an extra field' => ['ip' => '203.0.113.7'],
            'an experiment variant' => ['variant' => 'b'],
            'an unknown variant' => ['variant' => 'c'],
            'a variant that is null' => ['variant' => null],
            'services accepted on their own' => ['services' => ['youtube', 'maps-2']],
            'services as an object' => ['services' => ['youtube' => true]],
            'services that are null' => ['services' => null],
            'a service twice' => ['services' => ['youtube', 'youtube']],
            'a service key with capitals' => ['services' => ['YouTube']],
            'a service key with a line break' => ['services' => ["youtube\n"]],
            'a service that is not a key' => ['services' => [1]],
            'more than 200 services' => ['services' => array_map(fn (int $n): string => "s{$n}", range(1, 201))],
        ];
        foreach ($variants as $name => $overrides) {
            $cases[$name] = [(string) json_encode([...(array) json_decode(self::VALID, true), ...$overrides])];
        }

        $missing = json_decode(self::VALID, true);
        unset($missing['tcString']);
        $cases['a missing field'] = [(string) json_encode($missing)];

        return $cases;
    }

    #[Test]
    #[DataProvider('beacons')]
    public function the_hand_check_agrees_with_the_schema(string $json): void
    {
        $decoded = json_decode($json, false);

        $this->assertSame(
            $this->schemaErrors('Beacon', $json) === [],
            $decoded instanceof stdClass && RecordConsent::isBeacon($decoded),
        );
    }
}
