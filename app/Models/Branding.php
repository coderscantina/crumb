<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A team's white-label branding. A team without a row, or a null column,
 * keeps the install brand; read the result through App\Support\Brand.
 *
 * @property string $id
 * @property string $team_id
 * @property string|null $name
 * @property string|null $logo_attachment_id
 * @property string|null $accent
 * @property string|null $support_email
 * @property string|null $support_url
 * @property-read Attachment|null $logo
 */
#[Fillable(['name', 'accent', 'support_email', 'support_url'])]
class Branding extends Model
{
    use BelongsToTeam;

    /**
     * @return BelongsTo<Attachment, $this>
     */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'logo_attachment_id')->withoutTeamScope();
    }
}
