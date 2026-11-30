<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a project is scanned: weekly or on demand only, and the start URLs.
 * Without a row, or with no start URLs, each domain's home page is the start.
 * A test environment can hold basic auth credentials, encrypted, which the
 * scanner sends only to the environment's own domains (0026).
 *
 * @property string $id
 * @property string $team_id
 * @property string $project_id
 * @property array<int, string> $start_urls
 * @property bool $weekly
 * @property array{username: string, password: string}|null $basic_auth
 */
#[Fillable(['project_id', 'start_urls', 'weekly', 'basic_auth'])]
class ScanSettings extends Model
{
    use BelongsToTeam;

    protected $table = 'scan_settings';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['start_urls' => '[]', 'weekly' => true, 'basic_auth' => null];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_urls' => 'array', 'weekly' => 'boolean', 'basic_auth' => 'encrypted:array'];
    }

    /** The project's row, or an unsaved one with the defaults. */
    public static function for(Project $project): self
    {
        return self::query()->firstWhere('project_id', $project->id)
            ?? new self(['project_id' => $project->id, 'start_urls' => [], 'weekly' => true]);
    }

    /**
     * The start URLs a scan uses: the ones set, or https://<domain>/ per domain.
     *
     * @return array<int, string>
     */
    public function startUrls(Project $project): array
    {
        return $this->start_urls !== [] ? $this->start_urls : self::defaultStartUrls($project);
    }

    /**
     * https://<domain>/ for each of the project's domains.
     *
     * @return array<int, string>
     */
    public static function defaultStartUrls(Project $project): array
    {
        return array_map(fn (string $domain): string => "https://{$domain}/", $project->domains);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
