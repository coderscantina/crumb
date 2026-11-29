<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ScanReportScope;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Which weekly scan report a person gets for a project, and the client a client-wide one covers. */
#[TypeScript]
final class ReportSubscriptionData extends Data
{
    public function __construct(
        public ScanReportScope $scope,
        public string $clientName,
    ) {}
}
