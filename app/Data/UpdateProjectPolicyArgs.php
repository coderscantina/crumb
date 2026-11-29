<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ConsentMode;
use App\Models\Project;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\Between;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The arguments `projects.updatePolicy` takes: the default mode, the region overrides, the re-ask wait, the consent lifetime. */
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
        #[Between(1, Project::MAX_LIFETIME_DAYS)]
        public int $consentLifetimeDays = Project::LIFETIME_DAYS,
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
