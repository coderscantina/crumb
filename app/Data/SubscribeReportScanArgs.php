<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ScanReportScope;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Which weekly scan report the signed-in person wants, chosen on one project. */
#[TypeScript]
final class SubscribeReportScanArgs extends Data
{
    public function __construct(
        #[Ulid]
        public string $projectId,
        public ScanReportScope $scope,
    ) {}
}
