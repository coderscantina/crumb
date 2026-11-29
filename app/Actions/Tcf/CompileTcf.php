<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use App\Models\Project;
use App\Models\TcfList;
use App\Models\TcfSuspension;
use App\Models\TcfVendorList;
use Illuminate\Support\Carbon;
use RuntimeException;
use stdClass;

/**
 * The TCF part of a compiled project (docs/contracts/consent-model.md#tcf):
 * `$defs/TcfConfig` for the config, `$defs/TcfTexts` for each locale file,
 * and the scope entry that asks visitors again when vendors are added or
 * the TCF policy changes. TCF is off, and nothing of it is published, until
 * the installation has a CMP ID and the project enables it.
 *
 * @phpstan-import-type Text from TcfVendorList
 * @phpstan-import-type Vendor from TcfVendorList
 */
final class CompileTcf
{
    /**
     * The test CMP ID of tests and fixtures, the largest a TC string holds
     * and on no IAB list (docs/tcf.md). Accepted only in local and testing.
     */
    public const int TEST_CMP_ID = 4095;

    /** The purposes a publisher restriction may require consent for (0023). */
    public const array RESTRICTABLE_PURPOSES = [2, 7, 9, 10];

    /** @var array<string, array<string, string>> locale => crumb's TCF labels */
    private array $labels = [];

    /**
     * Null while TCF is off for the project, or the operator suspended it
     * (SuspendTcf), the translation key of what blocks a publish, or the
     * compiled TCF part.
     */
    public function execute(Project $project): CompiledTcf|string|null
    {
        $settings = $project->tcfSetting;
        if (config('crumb.tcf.cmp_id') === null || $settings === null || ! $settings->enabled || TcfSuspension::activeFor($project) !== null) {
            return null;
        }
        if ($settings->publisher_country_code === null) {
            return 'projects.problems.tcfCountry';
        }

        return $this->compile(
            selected: array_map(intval(...), $settings->vendors),
            country: $settings->publisher_country_code,
            selectedAtps: array_map(intval(...), $settings->atps),
            restrictions: array_map(intval(...), $settings->require_consent_purposes),
            locales: $project->locales,
        );
    }

    /**
     * The TCF part of a published config compiled again from the newest
     * Global Vendor List, with the vendor selection and the country it was
     * published with: what a system publication on a new list writes
     * (0023). Null when the config has no TCF part or the installation no
     * CMP ID any more.
     */
    public function refresh(stdClass $config): CompiledTcf|string|null
    {
        $tcf = $config->tcf ?? null;
        if (config('crumb.tcf.cmp_id') === null || ! $tcf instanceof stdClass) {
            return null;
        }

        /** @var array<int, int> $vendors */
        $vendors = $tcf->vendors;
        /** @var array<int, int> $atps */
        $atps = $tcf->atps ?? [];
        /** @var array<int, int> $restrictions */
        $restrictions = $tcf->requireConsentPurposes ?? [];
        /** @var array<int, string> $locales */
        $locales = $config->locales->available;

        return $this->compile($vendors, $tcf->publisherCountryCode, $atps, $restrictions, $locales);
    }

    /**
     * @param  array<int, int>  $selected  GVL vendor IDs
     * @param  array<int, int>  $selectedAtps  Google ad tech provider IDs
     * @param  array<int, int>  $restrictions  purposes flexible vendors must ask consent for
     * @param  array<int, string>  $locales
     */
    private function compile(array $selected, string $country, array $selectedAtps, array $restrictions, array $locales): CompiledTcf|string
    {
        $cmp = self::cmpProblem((int) config('crumb.tcf.cmp_id'));
        if ($cmp !== null) {
            return $cmp;
        }

        $list = TcfVendorList::latest();
        if ($list === null) {
            return 'projects.problems.tcfVendorList';
        }

        $active = $list->activeVendors();
        $vendors = array_values(array_unique(array_filter($selected, fn (int $id): bool => isset($active[$id]))));
        sort($vendors);
        if ($vendors === []) {
            return 'projects.problems.tcfVendors';
        }

        $atps = self::atps($list, $selectedAtps);
        $restrictions = array_values(array_intersect(self::RESTRICTABLE_PURPOSES, $restrictions));
        $texts = [];
        foreach ($locales as $locale) {
            $texts[$locale] = [
                ...$this->texts($list, $locale, array_map(fn (int $id): array => $active[$id], $vendors)),
                // Optional in the schema: present exactly when the config has atps.
                ...($atps !== [] ? ['atps' => $atps] : []),
            ];
        }

        return new CompiledTcf(
            config: [
                'cmpId' => (int) config('crumb.tcf.cmp_id'),
                'cmpVersion' => (int) config('crumb.tcf.cmp_version'),
                'gvlVersion' => $list->version,
                'policyVersion' => $list->policy_version,
                'vendors' => $vendors,
                'publisherCountryCode' => $country,
                // Optional in the schema, like atps: absent means none.
                ...($restrictions !== [] ? ['requireConsentPurposes' => $restrictions] : []),
                ...($atps !== [] ? ['atps' => array_column($atps, 'id')] : []),
            ],
            locales: $texts,
        );
    }

    /**
     * The selected ad tech providers Google's list still has and the GVL
     * does not, with a web privacy URL, in ID order: the banner names each
     * with its privacy link, which Google's AC spec requires.
     *
     * @param  array<int, int>  $selected
     * @return array<int, array{id: int, name: string, privacyUrl: string}>
     */
    private static function atps(TcfVendorList $list, array $selected): array
    {
        $providers = TcfList::atps($list) ?? [];
        $atps = [];
        foreach (array_unique($selected) as $id) {
            $url = self::web($providers[$id]['privacyUrl'] ?? null);
            if ($url !== null) {
                $atps[$id] = ['id' => $id, 'name' => $providers[$id]['name'], 'privacyUrl' => $url];
            }
        }
        ksort($atps);

        return array_values($atps);
    }

    /**
     * What is wrong with the CMP ID by IAB's CMP list: not synced yet, not
     * on it, or deleted from it (controls catalogue tech 5).
     */
    public static function cmpProblem(int $cmpId): ?string
    {
        if ($cmpId === self::TEST_CMP_ID && app()->environment(['local', 'testing'])) {
            return null;
        }

        $cmps = TcfList::cmps();
        $deleted = $cmps[$cmpId]['deletedDate'] ?? null;

        return match (true) {
            $cmps === null => 'projects.problems.tcfCmpList',
            ! isset($cmps[$cmpId]) => 'projects.problems.tcfCmpUnlisted',
            $deleted !== null && Carbon::parse($deleted)->isPast() => 'projects.problems.tcfCmpDeleted',
            default => null,
        };
    }

    /**
     * `$defs/TcfTexts` in one locale: IAB's translation where it has one,
     * the GVL's English otherwise, for the standard texts too.
     *
     * @param  array<int, Vendor>  $vendors
     * @return array<string, mixed>
     */
    private function texts(TcfVendorList $list, string $locale, array $vendors): array
    {
        $translation = $list->translations[$locale] ?? [];
        $texts = ['labels' => $this->labels($locale)];

        foreach (TcfVendorList::GROUPS as $group) {
            $entries = [];
            foreach ($list->document[$group] ?? [] as $id => $english) {
                $entries[(string) $id] = $this->text($translation[$group][$id] ?? null, $english);
            }
            $texts[$group] = (object) $entries;
        }

        // Optional in the schema: the GVL's standard text shown with the features.
        $features = trim((string) (($translation['standardTexts']['features'] ?? null) ?: ($list->document['standardTexts']['features'] ?? '')));
        if ($features !== '') {
            $texts['standardTexts'] = ['features' => $features];
        }

        $texts['vendors'] = array_values(array_filter(array_map(fn (array $vendor): ?array => $this->vendor($vendor, $locale), $vendors)));

        return $texts;
    }

    /**
     * @param  Text|null  $translated
     * @param  Text  $english
     * @return array{name: string, description: string, illustrations: array<int, string>}
     */
    private function text(?array $translated, array $english): array
    {
        // A translation may lack a field (IAB's older files have no illustrations): English fills it.
        $field = fn (string $key): mixed => ($translated[$key] ?? null) ?: ($english[$key] ?? null);

        return [
            'name' => trim((string) $field('name')),
            'description' => trim((string) $field('description')),
            'illustrations' => array_values(array_map(trim(...), (array) $field('illustrations'))),
        ];
    }

    /**
     * One `$defs/TcfVendor`, with the vendor's URLs in this locale's
     * language where it gives them. Null for a vendor without a privacy
     * policy URL, which the GVL does not allow, or with one that is not an
     * http(s) URL: the banner links it, and the list comes from a remote host.
     *
     * @param  Vendor  $vendor
     * @return array<string, mixed>|null
     */
    private function vendor(array $vendor, string $locale): ?array
    {
        $urls = $vendor['urls'] ?? [];
        $url = null;
        foreach ([$locale, 'en'] as $language) {
            foreach ($urls as $candidate) {
                if ($url === null && str_starts_with(strtolower($candidate['langId']), $language)) {
                    $url = $candidate;
                }
            }
        }
        $url ??= $urls[0] ?? null;
        $privacy = self::web($url['privacy'] ?? null);
        if ($privacy === null) {
            return null;
        }

        $ids = fn (string $key): array => array_values(array_map(intval(...), $vendor[$key] ?? []));
        $retention = $vendor['dataRetention'] ?? [];

        return [
            'id' => $vendor['id'],
            'name' => trim($vendor['name']),
            'purposes' => $ids('purposes'),
            'legIntPurposes' => $ids('legIntPurposes'),
            'flexiblePurposes' => $ids('flexiblePurposes'),
            'specialPurposes' => $ids('specialPurposes'),
            'features' => $ids('features'),
            'specialFeatures' => $ids('specialFeatures'),
            'dataCategories' => $ids('dataDeclaration'),
            'retention' => [
                'standard' => $retention['stdRetention'] ?? null,
                'purposes' => (object) ($retention['purposes'] ?? []),
                'specialPurposes' => (object) ($retention['specialPurposes'] ?? []),
            ],
            'privacyUrl' => $privacy,
            'legIntClaimUrl' => self::web($url['legIntClaim'] ?? null),
            'cookieMaxAgeSeconds' => ($vendor['usesCookies'] ?? false) ? ($vendor['cookieMaxAgeSeconds'] ?? null) : null,
            'cookieRefresh' => (bool) ($vendor['cookieRefresh'] ?? false),
            'usesNonCookieAccess' => (bool) ($vendor['usesNonCookieAccess'] ?? false),
            // Optional in the schema: absent where the GVL gives none or no web URL.
            ...(($disclosure = self::web(self::trimmed($vendor['deviceStorageDisclosureUrl'] ?? null))) !== null ? ['deviceStorageDisclosureUrl' => $disclosure] : []),
        ];
    }

    /**
     * A GVL string without the white space around it, Unicode spaces too:
     * some vendors' URLs start with a non-breaking space.
     */
    private static function trimmed(mixed $value): ?string
    {
        return is_string($value) ? (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u', '', $value) : null;
    }

    /** The URL when it is an absolute http or https URL, else null. */
    private static function web(mixed $url): ?string
    {
        return is_string($url)
            && preg_match('#^https?://[^\s/?\#]+#i', $url) === 1
            && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    /**
     * crumb's own labels around the GVL texts, from locales/tcf/<locale>.json,
     * with English for every label the locale lacks, or for all of them
     * when it has no file yet: the runtime carries no fallback texts.
     *
     * @return array<string, string>
     */
    private function labels(string $locale): array
    {
        if (isset($this->labels[$locale])) {
            return $this->labels[$locale];
        }

        $directory = rtrim((string) config('crumb.locales_path'), '/').'/tcf/';
        $english = self::labelsIn("{$directory}en.json");

        return $this->labels[$locale] = $locale !== 'en' && is_file("{$directory}{$locale}.json")
            ? [...$english, ...array_filter(self::labelsIn("{$directory}{$locale}.json"), fn (string $label): bool => trim($label) !== '')]
            : $english;
    }

    /**
     * @return array<string, string>
     */
    private static function labelsIn(string $file): array
    {
        $source = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($source) || ! is_array($source['labels'] ?? null)) {
            throw new RuntimeException("{$file} has no labels.");
        }

        /** @var array<string, string> $labels */
        $labels = $source['labels'];

        return $labels;
    }
}
