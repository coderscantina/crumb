<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * The IAB Global Vendor List as `tcf:sync` last fetched it. One for the whole
 * installation; `document` is vendor-list.json, `translations` maps a
 * language to the purpose texts and standard texts of purposes-<lang>.json.
 *
 * @phpstan-type Text array{id: int, name: string, description?: string, illustrations?: array<int, string>}
 * @phpstan-type Vendor array{
 *     id: int,
 *     name: string,
 *     purposes?: array<int, int>,
 *     legIntPurposes?: array<int, int>,
 *     flexiblePurposes?: array<int, int>,
 *     specialPurposes?: array<int, int>,
 *     features?: array<int, int>,
 *     specialFeatures?: array<int, int>,
 *     dataDeclaration?: array<int, int>,
 *     dataRetention?: array{stdRetention?: int, purposes?: array<string, int>, specialPurposes?: array<string, int>},
 *     urls?: array<int, array{langId: string, privacy?: string, legIntClaim?: string}>,
 *     usesCookies?: bool,
 *     cookieMaxAgeSeconds?: int|null,
 *     cookieRefresh?: bool,
 *     usesNonCookieAccess?: bool,
 *     deviceStorageDisclosureUrl?: string,
 *     deletedDate?: string|null,
 * }
 * @phpstan-type Document array{
 *     vendorListVersion: int,
 *     tcfPolicyVersion: int,
 *     lastUpdated: string,
 *     purposes: array<int, Text>,
 *     specialPurposes: array<int, Text>,
 *     features: array<int, Text>,
 *     specialFeatures: array<int, Text>,
 *     dataCategories?: array<int, Text>,
 *     standardTexts?: StandardTexts,
 *     vendors: array<int, Vendor>,
 * }
 * @phpstan-type StandardTexts array{features?: string}
 * @phpstan-type Translation array{purposes?: array<int, Text>, specialPurposes?: array<int, Text>, features?: array<int, Text>, specialFeatures?: array<int, Text>, dataCategories?: array<int, Text>, standardTexts?: StandardTexts}
 *
 * @property string $id
 * @property int $version
 * @property int $policy_version
 * @property Carbon $last_updated
 * @property Document $document
 * @property array<string, Translation> $translations language => group => ID => text, and the standard texts. JSON object keys that are numbers decode to int keys
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TcfVendorList extends Model
{
    /** The text groups a translation file carries, as the locale files name them. */
    public const array GROUPS = ['purposes', 'specialPurposes', 'features', 'specialFeatures', 'dataCategories'];

    protected $guarded = [];

    /** The newest synced list, if any. */
    public static function latest(): ?self
    {
        return self::query()->orderByDesc('version')->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'policy_version' => 'integer',
            'last_updated' => 'datetime',
            'document' => 'array',
            'translations' => 'array',
        ];
    }

    /** A company name with only its letters and digits, lowercase, to match names across lists. */
    public static function comparable(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    /**
     * The active vendors' IDs by comparable name.
     *
     * @return array<string, int>
     */
    public function vendorsByName(): array
    {
        return array_flip(array_map(fn (array $vendor): string => self::comparable($vendor['name']), $this->activeVendors()));
    }

    /**
     * The vendors a project may select: listed and not deleted, by ID.
     *
     * @return array<int, Vendor>
     */
    public function activeVendors(): array
    {
        $vendors = [];
        foreach ($this->document['vendors'] as $vendor) {
            $deleted = $vendor['deletedDate'] ?? null;
            if ($deleted === null || Carbon::parse($deleted)->isFuture()) {
                $vendors[$vendor['id']] = $vendor;
            }
        }
        ksort($vendors);

        return $vendors;
    }
}
