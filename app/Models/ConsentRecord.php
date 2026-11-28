<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsentMode;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ConsentRecordFactory;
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
 * @property array<string, bool> $choices category => accepted
 * @property ConsentMode $mode
 * @property string|null $region
 * @property bool $gpc
 * @property string|null $tc_string
 * @property string|null $ip
 * @property string $browser
 * @property Carbon $created_at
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
            'choices' => 'array',
            'mode' => ConsentMode::class,
            'gpc' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
