<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One page of records, newest first. There is no total: counting a large
 * project's records would cost more than the page, so the list says
 * whether another page follows.
 */
#[TypeScript]
final class ConsentRecordPageData extends Data
{
    /**
     * @param  array<int, ConsentRecordData>  $data
     */
    public function __construct(
        #[DataCollectionOf(ConsentRecordData::class)]
        public array $data,
        public int $page,
        public int $perPage,
        public bool $hasMore,
    ) {}
}
