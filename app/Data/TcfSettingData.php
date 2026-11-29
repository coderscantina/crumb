<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\Tcf\CompileTcf;
use App\Models\Project;
use App\Models\Service;
use App\Models\TcfList;
use App\Models\TcfSetting;
use App\Models\TcfSuspension;
use App\Models\TcfVendorList;
use Illuminate\Support\Carbon;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A project's TCF settings for the TCF tab, with what the installation
 * offers: whether it has a CMP ID and which Global Vendor List it holds.
 * `cmpListed` says what IAB's CMP list knows of the CMP ID: `listed`,
 * `deleted`, `unlisted`, `test` for the test ID 4095, or `unsynced` before
 * the first sync. `version` is 0 until the settings were first saved;
 * nothing is selected before (0023). `vendorWarningAt` is the selection size above which the
 * editor warns that visitors can hardly weigh that many vendors.
 */
#[TypeScript]
final class TcfSettingData extends Data
{
    public const int VENDOR_WARNING_AT = 100;

    /**
     * @param  array<int, int>  $vendors
     * @param  array<int, int>  $atps  Google's ad tech providers for Additional Consent
     * @param  array<int, int>  $requireConsentPurposes  publisher restrictions
     * @param  array<int, TcfServiceData>  $services
     */
    public function __construct(
        public string $projectId,
        public ?int $cmpId,
        #[LiteralTypeScriptType("'listed' | 'deleted' | 'unlisted' | 'test' | 'unsynced'")]
        public string $cmpListed,
        public ?int $gvlVersion,
        public ?string $gvlUpdatedAt,
        public bool $enabled,
        public array $vendors,
        public ?string $publisherCountryCode,
        public array $atps,
        public array $requireConsentPurposes,
        public bool $resurfaceLink,
        public int $vendorWarningAt,
        /** Since when the operator keeps TCF off for the project (SuspendTcf), null while it is not suspended. */
        public ?string $suspendedAt,
        public int $version,
        #[DataCollectionOf(TcfServiceData::class)]
        public array $services,
    ) {}

    /** The row as it is now, for the 409 a stale save gets. */
    public static function fromModel(TcfSetting $setting): self
    {
        return self::fromProject($setting->project->setRelation('tcfSetting', $setting));
    }

    /** The project needs its `tcfSetting` and `services` loaded or loadable. */
    public static function fromProject(Project $project): self
    {
        $setting = $project->tcfSetting;
        $list = TcfVendorList::query()->select(['id', 'version', 'last_updated'])->orderByDesc('version')->first();
        $cmpId = config('crumb.tcf.cmp_id');

        return new self(
            projectId: $project->id,
            cmpId: is_int($cmpId) ? $cmpId : null,
            cmpListed: is_int($cmpId) ? self::cmpListed($cmpId) : 'unsynced',
            gvlVersion: $list?->version,
            gvlUpdatedAt: $list?->last_updated->toIso8601String(),
            enabled: $setting->enabled ?? false,
            vendors: array_values(array_map(intval(...), $setting->vendors ?? [])),
            publisherCountryCode: $setting?->publisher_country_code,
            atps: array_values(array_map(intval(...), $setting->atps ?? [])),
            requireConsentPurposes: array_values(array_map(intval(...), $setting->require_consent_purposes ?? [])),
            resurfaceLink: $setting->resurface_link ?? false,
            vendorWarningAt: self::VENDOR_WARNING_AT,
            suspendedAt: TcfSuspension::activeFor($project)?->created_at?->toIso8601String(),
            version: $setting->version ?? 0,
            services: $project->services->map(fn (Service $service): TcfServiceData => new TcfServiceData(
                id: $service->id,
                key: $service->key,
                name: $service->name,
                tcfVendor: $service->tcf_vendor,
            ))->values()->all(),
        );
    }

    private static function cmpListed(int $cmpId): string
    {
        $cmps = TcfList::cmps();
        $deleted = $cmps[$cmpId]['deletedDate'] ?? null;

        return match (true) {
            $cmps === null => 'unsynced',
            isset($cmps[$cmpId]) => $deleted !== null && Carbon::parse($deleted)->isPast() ? 'deleted' : 'listed',
            $cmpId === CompileTcf::TEST_CMP_ID => 'test',
            default => 'unlisted',
        };
    }
}
