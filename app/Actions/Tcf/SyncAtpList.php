<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use App\Models\TcfList;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Fetches Google's list of ad tech providers for Additional Consent
 * (https://support.google.com/admanager/answer/9681920), a CSV of provider
 * ID, name, privacy policy URL and domains, honouring its Cache-Control.
 * Keeps ID, name and privacy URL; the banner names each provider with its
 * privacy link. Does nothing while the installation has no CMP ID.
 */
final readonly class SyncAtpList
{
    public const string FRESH_UNTIL = 'tcf:atp-list-fresh-until';

    /** Google sends an hour; a day when it sends nothing. */
    private const int DEFAULT_MAX_AGE = 86400;

    private const array HEADER = ['provider_id', 'provider_name', 'policy_url'];

    public function __construct(private CachedFetch $fetch) {}

    /** The stored list, or null when TCF is off or the last one is still fresh. */
    public function execute(): ?TcfList
    {
        if (config('crumb.tcf.cmp_id') === null || ! $this->fetch->due(self::FRESH_UNTIL)) {
            return null;
        }

        $response = $this->fetch->get((string) config('crumb.tcf.atp_url'), json: false)->throw();
        $csv = fopen('php://memory', 'r+');
        if ($csv === false) {
            throw new RuntimeException('No memory stream for the ad tech provider list.');
        }
        fwrite($csv, ltrim($response->body(), "\u{FEFF}"));
        rewind($csv);

        $header = fgetcsv($csv, escape: '');
        if ($header === false || array_slice($header, 0, 3) !== self::HEADER) {
            throw new RuntimeException('The ad tech provider list has an unexpected header.');
        }

        $atps = [];
        while (($row = fgetcsv($csv, escape: '')) !== false) {
            [$id, $name, $url] = array_map(fn (?string $field): string => trim((string) $field), [...$row, null, null, null]);
            if (ctype_digit($id) && (int) $id > 0 && $name !== '' && $url !== '') {
                $atps[(int) $id] = ['name' => $name, 'privacyUrl' => $url];
            }
        }
        fclose($csv);
        if ($atps === []) {
            throw new RuntimeException('The ad tech provider list is empty.');
        }
        ksort($atps);

        $this->fetch->remember(self::FRESH_UNTIL, $response, self::DEFAULT_MAX_AGE);
        $modified = $response->header('Last-Modified');

        return TcfList::store(TcfList::ATPS, $modified !== '' ? Carbon::parse($modified) : null, $atps);
    }
}
