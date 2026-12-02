<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExperimentStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use App\Support\Theme;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A banner experiment (decision 0024): variant b of a project's banner, shown
 * to `split` percent of new visitors while it runs. Variant b differs in
 * layout, position, tokens and first-layer texts; its custom CSS is always
 * the project's own. Once started it no longer changes, so its results
 * compare one fixed design with the main banner. Auditable, so its start,
 * stop and apply keep who and when (ExperimentStepData).
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property int $split percent of visitors on variant b, 10 to 90
 * @property array{layout: string, position: string, tokens: array<string, string>} $theme
 * @property array<string, array<string, string>> $texts locale => first-layer text path => override
 * @property Carbon|null $started_at
 * @property Carbon|null $stopped_at
 * @property Carbon|null $applied_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['project_id', 'split', 'theme', 'texts'])]
class Experiment extends Model
{
    use Auditable;
    use BelongsToTeam;

    /** The first-layer texts variant b may override. */
    public const array TEXTS = ['banner.title', 'banner.description', 'banner.acceptAll', 'banner.rejectAll', 'banner.settings'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'split' => 'integer',
            'theme' => 'array',
            'texts' => 'array',
            'started_at' => 'datetime',
            'stopped_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function status(): ExperimentStatus
    {
        return match (true) {
            $this->applied_at !== null => ExperimentStatus::Applied,
            $this->stopped_at !== null => ExperimentStatus::Stopped,
            $this->started_at !== null => ExperimentStatus::Running,
            default => ExperimentStatus::Draft,
        };
    }

    /**
     * Variant b's full theme (`$defs/Theme`) with the project's custom CSS,
     * settings button, language switcher and service switches, so variant b's
     * visitors can reopen their settings, change the language and choose the
     * same way too.
     *
     * @return array{layout: string, position: string, tokens: array<string, string>, css: string, settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string, languageSwitcher?: true, serviceSwitches?: false}
     */
    public function themeFor(Project $project): array
    {
        return [
            ...$this->theme,
            'css' => $project->theme['css'],
            ...Theme::trigger($project->theme),
            ...(($project->theme['languageSwitcher'] ?? false) ? ['languageSwitcher' => true] : []),
            ...(($project->theme['serviceSwitches'] ?? true) ? [] : ['serviceSwitches' => false]),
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
