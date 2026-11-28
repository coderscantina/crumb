<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ConsentSetting;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How many months the current team keeps its consent records. */
#[TypeScript]
final class UpdateConsentSettingArgs extends Data
{
    public function __construct(
        #[Between(1, ConsentSetting::MAX_RETENTION_MONTHS)]
        public int $retentionMonths,
    ) {}
}
