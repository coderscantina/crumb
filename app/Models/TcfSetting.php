<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Kit\Reactive\Concurrency\Versioned;

/**
 * A project's TCF settings, created the first time someone saves them.
 * `vendors` are GVL vendor IDs. TCF reaches the published config only when
 * the project enables it and the installation has a CMP ID.
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property bool $enabled
 * @property array<int, int> $vendors
 * @property string|null $publisher_country_code
 * @property array<int, int> $atps Google's ad tech provider IDs for Additional Consent
 * @property array<int, int> $require_consent_purposes publisher restrictions: of 2, 7, 9 and 10, the purposes flexible vendors must ask consent for
 * @property bool $resurface_link every page links to the settings, so no settings button is needed (0023)
 * @property int $version
 */
#[Fillable(['project_id', 'enabled', 'vendors', 'publisher_country_code', 'atps', 'require_consent_purposes', 'resurface_link'])]
class TcfSetting extends Model
{
    use Auditable;
    use BelongsToTeam;
    use Versioned;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'enabled' => false,
        'vendors' => '[]',
        'atps' => '[]',
        'require_consent_purposes' => '[]',
        'resurface_link' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'vendors' => 'array', 'atps' => 'array', 'require_consent_purposes' => 'array', 'resurface_link' => 'boolean'];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
