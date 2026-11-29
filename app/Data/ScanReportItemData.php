<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\FindingType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A finding that appeared or went away since the scan before. */
#[TypeScript]
final class ScanReportItemData extends Data
{
    public function __construct(
        public FindingType $type,
        public string $name,
        public ?string $scope,
        public bool $violation,
    ) {}
}
