<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use App\Models\TcfList;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Fetches IAB's list of registered CMPs, honouring its Cache-Control, so a
 * TCF publish can check that the installation's CMP ID is registered and
 * not deleted (controls catalogue tech 5, Google's error 3.1). Does nothing
 * while the installation has no CMP ID.
 */
final readonly class SyncCmpList
{
    public const string FRESH_UNTIL = 'tcf:cmp-list-fresh-until';

    /** IAB sends a week; the same when it sends nothing. */
    private const int DEFAULT_MAX_AGE = 604800;

    public function __construct(private CachedFetch $fetch) {}

    /** The stored list, or null when TCF is off or the last one is still fresh. */
    public function execute(): ?TcfList
    {
        if (config('crumb.tcf.cmp_id') === null || ! $this->fetch->due(self::FRESH_UNTIL)) {
            return null;
        }

        $response = $this->fetch->get((string) config('crumb.tcf.cmp_list_url'))->throw();
        $document = $response->json();
        if (! is_array($document) || ! is_array($document['cmps'] ?? null) || $document['cmps'] === []) {
            throw new RuntimeException('The CMP list has an unexpected shape.');
        }

        $cmps = [];
        foreach ($document['cmps'] as $cmp) {
            if (is_array($cmp) && is_int($cmp['id'] ?? null) && is_string($cmp['name'] ?? null)) {
                $deleted = $cmp['deletedDate'] ?? null;
                $cmps[$cmp['id']] = ['name' => trim($cmp['name']), 'deletedDate' => is_string($deleted) ? $deleted : null];
            }
        }
        ksort($cmps);

        $this->fetch->remember(self::FRESH_UNTIL, $response, self::DEFAULT_MAX_AGE);

        return TcfList::store(TcfList::CMPS, is_string($document['lastUpdated'] ?? null) ? Carbon::parse($document['lastUpdated']) : null, $cmps);
    }
}
