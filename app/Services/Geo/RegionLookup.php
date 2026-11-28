<?php

declare(strict_types=1);

namespace App\Services\Geo;

use Illuminate\Container\Attributes\Config;
use MaxMind\Db\Reader;

/**
 * An address's consent region from the DB-IP Lite city database
 * (`geo:download`): the ISO country code, or `US-<state>` in the United
 * States. Groups such as EEA are the runtime's to resolve. Without the
 * database file, or for an address it does not know, the answer is null and
 * the runtime asks the opt-in way.
 */
final class RegionLookup
{
    /**
     * DB-IP Lite names subdivisions in English only, without ISO codes.
     *
     * @var array<string, string>
     */
    private const array US_STATES = [
        'Alabama' => 'AL', 'Alaska' => 'AK', 'Arizona' => 'AZ', 'Arkansas' => 'AR', 'California' => 'CA',
        'Colorado' => 'CO', 'Connecticut' => 'CT', 'Delaware' => 'DE', 'District of Columbia' => 'DC',
        'Florida' => 'FL', 'Georgia' => 'GA', 'Hawaii' => 'HI', 'Idaho' => 'ID', 'Illinois' => 'IL',
        'Indiana' => 'IN', 'Iowa' => 'IA', 'Kansas' => 'KS', 'Kentucky' => 'KY', 'Louisiana' => 'LA',
        'Maine' => 'ME', 'Maryland' => 'MD', 'Massachusetts' => 'MA', 'Michigan' => 'MI', 'Minnesota' => 'MN',
        'Mississippi' => 'MS', 'Missouri' => 'MO', 'Montana' => 'MT', 'Nebraska' => 'NE', 'Nevada' => 'NV',
        'New Hampshire' => 'NH', 'New Jersey' => 'NJ', 'New Mexico' => 'NM', 'New York' => 'NY',
        'North Carolina' => 'NC', 'North Dakota' => 'ND', 'Ohio' => 'OH', 'Oklahoma' => 'OK', 'Oregon' => 'OR',
        'Pennsylvania' => 'PA', 'Rhode Island' => 'RI', 'South Carolina' => 'SC', 'South Dakota' => 'SD',
        'Tennessee' => 'TN', 'Texas' => 'TX', 'Utah' => 'UT', 'Vermont' => 'VT', 'Virginia' => 'VA',
        'Washington' => 'WA', 'West Virginia' => 'WV', 'Wisconsin' => 'WI', 'Wyoming' => 'WY',
    ];

    public function __construct(#[Config('crumb.geo.database')] private readonly string $database) {}

    public function region(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || ! is_file($this->database)) {
            return null;
        }

        $reader = new Reader($this->database);
        $record = $reader->get($ip);
        $reader->close();

        $country = is_array($record) ? ($record['country']['iso_code'] ?? null) : null;

        if (! is_string($country) || preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            return null;
        }

        if ($country === 'US') {
            $state = self::US_STATES[$record['subdivisions'][0]['names']['en'] ?? ''] ?? null;

            return $state === null ? 'US' : "US-{$state}";
        }

        return $country;
    }
}
