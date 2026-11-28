<?php

declare(strict_types=1);

namespace App\Actions\Tcf;

use App\Models\TcfVendorList;
use App\Support\LocaleSources;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Fetches the IAB Global Vendor List and its purpose translations from the
 * server, never from a browser, and caches them the way the spec requires:
 * no request before the Cache-Control max-age of the last response has run
 * out ("Accessing and caching the Global Vendor List"). Does nothing while
 * the installation has no CMP ID, so an installation without TCF never
 * calls IAB.
 */
final readonly class SyncVendorList
{
    /** Until when the last response may be reused, in Unix seconds. */
    public const string FRESH_UNTIL = 'tcf:vendor-list-fresh-until';

    /** IAB answers with a max-age; a week when it does not, the GVL's own update rhythm. */
    private const int DEFAULT_MAX_AGE = 604800;

    /** Crumb locales whose IAB translation file has another name. */
    private const array TRANSLATION_FILES = ['pt' => 'pt-pt'];

    public function __construct(private LocaleSources $sources) {}

    /**
     * The newly stored list, or null when TCF is off, the cached list is
     * still fresh, or IAB published no newer version.
     */
    public function execute(): ?TcfVendorList
    {
        if (config('crumb.tcf.cmp_id') === null || (int) Cache::get(self::FRESH_UNTIL, 0) > now()->getTimestamp()) {
            return null;
        }

        $response = $this->get('vendor-list.json')->throw();
        $document = $response->json();
        if (! is_array($document) || ! is_int($document['vendorListVersion'] ?? null) || ! is_int($document['tcfPolicyVersion'] ?? null) || ! is_array($document['vendors'] ?? null) || ! is_array($document['purposes'] ?? null)) {
            throw new RuntimeException('The Global Vendor List has an unexpected shape.');
        }

        Cache::put(self::FRESH_UNTIL, now()->getTimestamp() + $this->maxAge($response));

        $latest = TcfVendorList::latest();
        if ($latest !== null && $latest->version >= $document['vendorListVersion']) {
            return null;
        }

        $translations = [];
        foreach ($this->sources->locales() as $locale) {
            if ($locale === 'en') {
                continue;
            }
            $translation = $this->get('purposes-'.(self::TRANSLATION_FILES[$locale] ?? $locale).'.json');
            $texts = $translation->successful() ? $translation->json() : null;
            if (is_array($texts)) {
                $translations[$locale] = array_intersect_key($texts, array_flip(TcfVendorList::GROUPS));
            }
        }

        return DB::transaction(function () use ($document, $translations): TcfVendorList {
            $list = TcfVendorList::query()->create([
                'version' => $document['vendorListVersion'],
                'policy_version' => $document['tcfPolicyVersion'],
                'last_updated' => Carbon::parse((string) ($document['lastUpdated'] ?? 'now')),
                'document' => $document,
                'translations' => $translations,
            ]);
            // Publications keep what they compiled from older lists.
            TcfVendorList::query()->whereKeyNot($list->id)->delete();

            return $list;
        });
    }

    private function get(string $file): Response
    {
        return Http::acceptJson()
            ->withOptions(['decode_content' => 'gzip, deflate'])
            ->timeout(30)
            ->get(config('crumb.tcf.gvl_url').'/'.$file);
    }

    private function maxAge(Response $response): int
    {
        return preg_match('/max-age=(\d+)/', $response->header('Cache-Control'), $match) === 1 ? (int) $match[1] : self::DEFAULT_MAX_AGE;
    }
}
