<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ConsentMode;

/**
 * The regions where consent must be asked before anything runs (decision
 * 0006): the EEA, each of its countries, the UK and Switzerland. A project
 * may never set opt-out there, and a project whose default is opt-out names
 * them with opt-in, so a visitor there is never asked the opt-out way.
 */
final class Regions
{
    /** EU 27 plus Iceland, Liechtenstein and Norway, as the runtime's EEA group. */
    public const array EEA = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE',
        'IS', 'IT', 'LI', 'LT', 'LU', 'LV', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    /** What an opt-out default must override with opt-in. */
    public const array OPT_IN_GROUPS = ['EEA', 'UK', 'CH'];

    public static function optInOnly(string $region): bool
    {
        return in_array($region, [...self::EEA, ...self::OPT_IN_GROUPS, 'GB'], true);
    }

    /**
     * What breaks the rule, by field; empty when the policy may be saved.
     *
     * @param  array<string, string>  $regions  region => mode
     * @return array<string, string>
     */
    public static function violations(ConsentMode $default, array $regions): array
    {
        foreach ($regions as $region => $mode) {
            if ($mode === ConsentMode::OptOut->value && self::optInOnly((string) $region)) {
                return ['policyRegions' => __('projects.policy.optInOnly')];
            }
        }

        if ($default === ConsentMode::OptOut) {
            foreach (self::OPT_IN_GROUPS as $group) {
                if (($regions[$group] ?? null) !== ConsentMode::OptIn->value) {
                    return ['policyDefault' => __('projects.policy.defaultOptOut')];
                }
            }
        }

        return [];
    }
}
