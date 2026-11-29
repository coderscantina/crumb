<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ConsentOutcome;
use App\Models\ConsentRecord;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One page of a project's latest records, narrowed the way an export is: a
 * range of UTC days, the outcome and the region (`none` for a record
 * without one), each optional.
 */
#[TypeScript]
final class ListConsentRecordArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        #[DateFormat('Y-m-d')]
        public ?string $from = null,
        #[DateFormat('Y-m-d'), AfterOrEqual('from')]
        public ?string $to = null,
        public ?ConsentOutcome $outcome = null,
        #[Regex(ConsentRecord::REGION_FILTER)]
        public ?string $region = null,
        #[Min(1), Max(10_000)]
        public int $page = 1,
    ) {}
}
