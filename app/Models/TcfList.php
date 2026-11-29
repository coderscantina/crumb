<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * A list `tcf:sync` keeps for the whole installation besides the Global
 * Vendor List, one row per list, replaced on every sync that brings a new
 * one. `entries` maps an ID to its entry.
 *
 * @phpstan-type Cmp array{name: string, deletedDate: string|null}
 * @phpstan-type Atp array{name: string, privacyUrl: string}
 *
 * @property string $name
 * @property Carbon|null $last_updated
 * @property array<int, array<string, string|null>> $entries
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TcfList extends Model
{
    /** IAB's registered CMPs (https://cmp-list.consensu.org/v2/cmp-list.json). */
    public const string CMPS = 'cmps';

    /** Google's ad tech providers for Additional Consent. */
    public const string ATPS = 'atps';

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_updated' => 'datetime', 'entries' => 'array'];
    }

    /**
     * IAB's CMP list by CMP ID, null until the first sync.
     *
     * @return array<int, Cmp>|null
     */
    public static function cmps(): ?array
    {
        /** @var array<int, Cmp>|null $entries */
        $entries = self::query()->find(self::CMPS)?->entries;

        return $entries;
    }

    /**
     * Google's ad tech providers by ID, without those the Global Vendor List
     * also lists, by name: they take part through the TC string, and Google
     * ignores their Additional Consent entries (Google's AC spec). Null until
     * the first sync.
     *
     * @return array<int, Atp>|null
     */
    public static function atps(?TcfVendorList $gvl): ?array
    {
        /** @var array<int, Atp>|null $atps */
        $atps = self::query()->find(self::ATPS)?->entries;
        if ($atps === null || $gvl === null) {
            return $atps;
        }

        $listed = array_flip(array_map(fn (array $vendor): string => self::comparable($vendor['name']), $gvl->activeVendors()));

        return array_filter($atps, fn (array $atp): bool => ! isset($listed[self::comparable($atp['name'])]));
    }

    /** A company name with only its letters and digits, lowercase. */
    private static function comparable(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    /**
     * Stores a list, replacing the one before.
     *
     * @param  array<int, array<string, string|null>>  $entries
     */
    public static function store(string $name, ?Carbon $lastUpdated, array $entries): self
    {
        return self::query()->updateOrCreate(['name' => $name], ['last_updated' => $lastUpdated, 'entries' => $entries]);
    }
}
