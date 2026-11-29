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
     * Stores a list, replacing the one before.
     *
     * @param  array<int, array<string, string|null>>  $entries
     */
    public static function store(string $name, ?Carbon $lastUpdated, array $entries): self
    {
        return self::query()->updateOrCreate(['name' => $name], ['last_updated' => $lastUpdated, 'entries' => $entries]);
    }
}
