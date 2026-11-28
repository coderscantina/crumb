<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ConsentSetting;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How long the current team keeps consent records, and the bounds it may choose from. */
#[TypeScript]
final class ConsentSettingData extends Data
{
    public function __construct(
        public int $retentionMonths,
        public int $defaultMonths,
        public int $maxMonths,
    ) {}

    /** A team's settings row, or the defaults for a team without one. */
    public static function of(?ConsentSetting $settings): self
    {
        return new self(
            retentionMonths: $settings->retention_months ?? ConsentSetting::defaultRetentionMonths(),
            defaultMonths: ConsentSetting::defaultRetentionMonths(),
            maxMonths: ConsentSetting::MAX_RETENTION_MONTHS,
        );
    }
}
