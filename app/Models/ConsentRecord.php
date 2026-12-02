<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsentMode;
use App\Enums\ConsentOutcome;
use App\Models\Concerns\BelongsToTeam;
use Carbon\CarbonInterface;
use Database\Factories\ConsentRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One visitor choice as the consent endpoint received it: the proof a client
 * shows when asked what a visitor agreed to. Written by RecordConsent, never
 * changed, deleted only by `consent:purge` once its team's retention has
 * passed, even when its project or team is gone. `ip` is the network, never the address; `browser` the family,
 * never the user agent.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property string $consent_id
 * @property int $config_version
 * @property array<string, bool> $choices category => accepted, by key
 * @property list<string>|null $services keys of the services accepted on their own, their category being false in the choices (0028)
 * @property ConsentMode $mode
 * @property string|null $region
 * @property bool $gpc
 * @property string|null $tc_string
 * @property string|null $ac_string Google's Additional Consent string, on TCF projects with ad tech providers
 * @property string|null $ip
 * @property string $browser
 * @property Carbon $created_at
 * @property string|null $variant `a` or `b` on a first answer during a banner experiment
 * @property bool $test from a test environment: kept 30 days, never exported or counted (0026)
 */
class ConsentRecord extends Model
{
    use BelongsToTeam;

    /** @use HasFactory<ConsentRecordFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /** Days a test environment's records are kept (0026). */
    public const int TEST_RETENTION_DAYS = 30;

    /** A region filter: a country, a US state (`US-CA`), or `none` for records without a region. */
    public const string REGION_FILTER = '/^([A-Z]{2}(-[A-Z0-9]{1,3})?|none)$/';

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
            'services' => 'array',
            'mode' => ConsentMode::class,
            'gpc' => 'boolean',
            'test' => 'boolean',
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
     * Narrows to a range of UTC days, the visitor's outcome and the region,
     * each left out when null: the one place the records list and the exports
     * read their filters from. The outcome is read off the stored JSON text;
     * category keys are slugs, so `:false` and `: false` (MySQL's spelling)
     * only ever match a value. Services accepted on their own make it partial.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function narrowed(Builder $query, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?ConsentOutcome $outcome = null, ?string $region = null): void
    {
        $refused = fn (Builder $query) => $query->where('choices', 'like', '%:false%')->orWhere('choices', 'like', '%: false%');
        $granted = fn (Builder $query) => $query->where('choices', 'like', '%:true%')->orWhere('choices', 'like', '%: true%');

        $query
            ->when($from, fn (Builder $query, CarbonInterface $from) => $query->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn (Builder $query, CarbonInterface $to) => $query->where('created_at', '<', $to->copy()->addDay()->startOfDay()))
            ->when($outcome === ConsentOutcome::Accepted, fn (Builder $query) => $query->whereNot($refused))
            ->when($outcome === ConsentOutcome::Rejected, fn (Builder $query) => $query->where($refused)->whereNot($granted)->whereNull('services'))
            ->when($outcome === ConsentOutcome::Partial, fn (Builder $query) => $query->where($refused)->where(fn (Builder $query) => $query->where($granted)->orWhereNotNull('services')))
            ->when($region === 'none', fn (Builder $query) => $query->whereNull('region'))
            ->when($region !== null && $region !== 'none', fn (Builder $query) => $query->where('region', $region));
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
