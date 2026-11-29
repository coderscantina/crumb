<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Consent statistics of a period and of the period before it, both `days`
 * UTC days long; the period starts on `from` and ends today. `current` and
 * `previous` hold one value per day. `countedUntil` is how far the rollup
 * has counted, null before its first run. Categories come in the banner's
 * order; modes, regions and browsers largest first, regions cut to the
 * largest twelve.
 */
#[TypeScript]
final class ConsentStatsData extends Data
{
    /**
     * @param  array<int, ConsentSegmentData>  $categories
     * @param  array<int, ConsentSegmentData>  $modes
     * @param  array<int, ConsentSegmentData>  $regions
     * @param  array<int, ConsentSegmentData>  $browsers
     */
    public function __construct(
        public string $from,
        public int $days,
        public ?string $countedUntil,
        public ConsentSeriesData $current,
        public ConsentSeriesData $previous,
        #[DataCollectionOf(ConsentSegmentData::class)]
        public array $categories,
        #[DataCollectionOf(ConsentSegmentData::class)]
        public array $modes,
        #[DataCollectionOf(ConsentSegmentData::class)]
        public array $regions,
        #[DataCollectionOf(ConsentSegmentData::class)]
        public array $browsers,
    ) {}
}
