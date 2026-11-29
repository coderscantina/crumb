<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ConsentMode;
use App\Enums\GoogleConsentMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `projects.updatePolicy` takes: the default mode, the region
 * overrides, the re-ask waits and Google Consent Mode. A setting left out
 * keeps its saved value.
 */
#[TypeScript]
final class UpdateProjectPolicyArgs extends Data
{
    /**
     * @param  array<int, RegionModeData>  $policyRegions
     */
    public function __construct(
        #[Ulid]
        public string $id,
        public int $version,
        public ConsentMode $policyDefault,
        #[DataCollectionOf(RegionModeData::class)]
        public array $policyRegions,
        #[Between(1, 3650)]
        public int $reaskAfterRejectDays,
        /** 6 to 13 months, the 13 months being the TCF cap (0023); null: 365 days. */
        #[Between(183, 396)]
        public int|null|Optional $reaskAfterAcceptDays = new Optional,
        public GoogleConsentMode|Optional $consentMode = new Optional,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'policyRegions' => ['present', 'array', 'max:300'],
            'policyRegions.*.region' => ['distinct'],
        ];
    }
}
