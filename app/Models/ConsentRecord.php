<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsentMode;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ConsentRecordFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One visitor choice as the consent endpoint received it: the proof a client
 * shows when asked what a visitor agreed to. Written by RecordConsent, never
 * changed, deleted only by `consent:purge` once its team's retention has
 * passed. `ip` is the network, never the address; `browser` the family,
 * never the user agent.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property string $consent_id
 * @property int $config_version
 * @property array<string, bool> $choices category => accepted, by key
 * @property ConsentMode $mode
 * @property string|null $region
 * @property bool $gpc
 * @property string|null $tc_string
 * @property string|null $ip
 * @property string $browser
 * @property Carbon $created_at
 * @property string|null $variant `a` or `b` on a first answer during a banner experiment
 */
class ConsentRecord extends Model
{
    use BelongsToTeam;

    /** @use HasFactory<ConsentRecordFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Consent records are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Consent records are deleted by consent:purge only.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config_version' => 'integer',
            'mode' => ConsentMode::class,
            'gpc' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * The choices by category key. MySQL stores JSON objects in its own key
     * order, so the order is set on reading, for lookups and exports that
     * read the same on every database.
     *
     * @return Attribute<array<string, bool>, array<string, bool>>
     */
    protected function choices(): Attribute
    {
        return Attribute::make(
            get: function (string $value): array {
                /** @var array<string, bool> $choices */
                $choices = json_decode($value, true, 2, JSON_THROW_ON_ERROR);
                ksort($choices);

                return $choices;
            },
            set: fn (array $choices): string => json_encode((object) $choices, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
