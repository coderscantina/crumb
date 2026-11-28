<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;

/**
 * A team's consent settings. A team without a row keeps the defaults, so
 * read the retention through `retentionMonths()`.
 *
 * @property string $id
 * @property string $team_id
 * @property int $retention_months
 */
#[Fillable(['retention_months'])]
class ConsentSettings extends Model
{
    use BelongsToTeam;

    /** The longest retention a team may set: ten years. */
    public const int MAX_RETENTION_MONTHS = 120;

    protected $table = 'consent_settings';

    /** How many months the team keeps consent records. */
    public static function retentionMonths(string $teamId): int
    {
        $months = self::query()->withoutTeamScope()->where('team_id', $teamId)->value('retention_months');

        return is_numeric($months) ? (int) $months : self::defaultRetentionMonths();
    }

    public static function defaultRetentionMonths(): int
    {
        return (int) config('crumb.consent.retention_months', 36);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['retention_months' => 'integer'];
    }
}
