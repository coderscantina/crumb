<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\Tcf\CompileTcf;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Ulid;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The arguments `tcfSettings.update` takes. `version` is the one the form
 * read, 0 while the project has no saved TCF settings. A setting left out
 * keeps its saved value.
 */
#[TypeScript]
final class UpdateTcfSettingArgs extends Data
{
    /**
     * @param  array<int, int>  $vendors
     * @param  array<int, TcfServiceVendorArgs>  $services
     * @param  array<int, int>|Optional  $atps
     * @param  array<int, int>|Optional  $requireConsentPurposes
     */
    public function __construct(
        #[Ulid]
        public string $projectId,
        public int $version,
        public bool $enabled,
        public array $vendors,
        #[Regex('/^[A-Z]{2}$/')]
        public ?string $publisherCountryCode,
        #[DataCollectionOf(TcfServiceVendorArgs::class)]
        public array $services,
        /** Every page links to the settings, so no settings button is needed. */
        public bool|Optional $resurfaceLink = new Optional,
        /** Google's ad tech providers for Additional Consent, from tcfSettings.atps. */
        public array|Optional $atps = new Optional,
        /** Publisher restrictions: of purposes 2, 7, 9 and 10, those flexible vendors must ask consent for. */
        public array|Optional $requireConsentPurposes = new Optional,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'vendors' => ['present', 'array', 'max:5000'],
            'vendors.*' => ['integer', 'min:1', 'distinct'],
            'services' => ['present', 'array', 'max:500'],
            'services.*.id' => ['distinct'],
            'atps' => ['array', 'max:2000'],
            'atps.*' => ['integer', 'min:1', 'distinct'],
            'requireConsentPurposes' => ['array', 'max:4'],
            'requireConsentPurposes.*' => ['integer', 'distinct', Rule::in(CompileTcf::RESTRICTABLE_PURPOSES)],
        ];
    }
}
