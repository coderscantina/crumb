<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Consent records per UTC day, oldest first: how many arrived, how many
 * accepted everything they were asked, how many rejected everything, and
 * how many came with a Global Privacy Control signal. The rest of a day's
 * records chose per category.
 */
#[TypeScript]
final class ConsentSeriesData extends Data
{
    /**
     * @param  array<int, int>  $records
     * @param  array<int, int>  $accepted
     * @param  array<int, int>  $rejected
     * @param  array<int, int>  $gpc
     */
    public function __construct(
        public array $records,
        public array $accepted,
        public array $rejected,
        public array $gpc,
    ) {}
}
