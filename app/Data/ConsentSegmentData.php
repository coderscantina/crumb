<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One slice of a period's consent records and of the period before: a mode,
 * a region (empty when unknown), a browser family or a category.
 * `accepted` and `rejected` count the records that accepted or rejected
 * everything; for a category they count that category, `records` those that
 * answered it, and `name` is set when it is a custom one.
 */
#[TypeScript]
final class ConsentSegmentData extends Data
{
    public function __construct(
        public string $segment,
        public ?string $name,
        public int $records,
        public int $accepted,
        public int $rejected,
        public int $previousRecords,
        public int $previousAccepted,
        public int $previousRejected,
    ) {}
}
