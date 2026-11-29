<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsentMode;
use App\Enums\PublicationStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Kit\Reactive\Concurrency\Versioned;

/**
 * One banner: the sites it runs on, its categories, services, texts, theme
 * and policy. What was published is in `publications`. `key` is the public
 * project key in every published file name and never changes.
 *
 * @property string $id
 * @property string $team_id
 * @property string $client_id
 * @property string $key
 * @property string $name
 * @property array<int, string> $domains
 * @property string $default_locale
 * @property array<int, string> $locales
 * @property string|null $privacy_policy_url
 * @property string|null $imprint_url
 * @property ConsentMode $policy_default
 * @property array<string, string> $policy_regions region => mode
 * @property int $reask_after_reject_days
 * @property int $consent_lifetime_days
 * @property string|null $cookie_domain parent domain the consent cookie is shared on
 * @property bool $link_handoff
 * @property array{layout: string, position: string, tokens: array<string, string>, css: string, floatingButton?: string|null} $theme
 * @property array<string, array<string, string>> $texts locale => text path => override
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'client_id', 'name', 'domains', 'default_locale', 'locales', 'privacy_policy_url', 'imprint_url',
    'policy_default', 'policy_regions', 'reask_after_reject_days', 'consent_lifetime_days', 'cookie_domain', 'link_handoff', 'theme', 'texts',
])]
class Project extends Model
{
    use Auditable;
    use BelongsToTeam;

    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    use Versioned;

    /** Six months, the re-ask wait the consent model defaults to. */
    public const int REASK_DAYS = 182;

    /** A year, how long a choice holds before the banner asks again. Chromium caps cookies at 400 days. */
    public const int LIFETIME_DAYS = 365;

    /** The longest consent lifetime: under Chromium's 400 day cookie cap, with room for clock skew. */
    public const int MAX_LIFETIME_DAYS = 395;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'domains' => '[]',
        'locales' => '[]',
        'policy_default' => 'opt-in',
        'policy_regions' => '{}',
        'reask_after_reject_days' => self::REASK_DAYS,
        'consent_lifetime_days' => self::LIFETIME_DAYS,
        'link_handoff' => false,
        // New projects show the floating button, so visitors can always
        // change or withdraw their choice; a theme without the key has none.
        'theme' => '{"layout":"box","position":"bottom-right","tokens":{},"css":"","floatingButton":"bottom-left"}',
        'texts' => '{}',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $project): void {
            $project->key ??= self::newKey();
        });

        static::deleted(function (self $project): void {
            $team = Team::query()->where('template_project_id', $project->id)->first();
            $team?->update(['template_project_id' => null]);
        });

        // The invariant the config schema states: necessary is always among
        // the categories, so every project starts with the fixed four.
        static::created(function (self $project): void {
            foreach (Category::FIXED as $position => $key) {
                $category = new Category([
                    'project_id' => $project->id,
                    'key' => $key,
                    'position' => $position,
                    'preselected' => $key === Category::NECESSARY,
                ]);
                $category->team_id = $project->team_id;
                $category->save();
            }
        });
    }

    /** Where published files are reachable, without a trailing slash. */
    public static function publishUrl(): string
    {
        return rtrim((string) config('crumb.publish.url'), '/');
    }

    /** Twelve lowercase letters and digits, unique across every team. */
    public static function newKey(): string
    {
        do {
            $key = Str::lower(Str::random(12));
        } while (self::query()->withoutTeamScope()->where('key', $key)->exists());

        return $key;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domains' => 'array',
            'locales' => 'array',
            'policy_default' => ConsentMode::class,
            'policy_regions' => 'array',
            'reask_after_reject_days' => 'integer',
            'consent_lifetime_days' => 'integer',
            'link_handoff' => 'boolean',
            'theme' => 'array',
            'texts' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->orderBy('id');
    }

    /**
     * @return HasMany<Publication, $this>
     */
    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    /**
     * The publish whose files are live: the highest published config version.
     *
     * @return HasOne<Publication, $this>
     */
    public function livePublication(): HasOne
    {
        return $this->hasOne(Publication::class)->ofMany(['config_version' => 'max'], fn ($query) => $query->where('status', PublicationStatus::Published));
    }

    /**
     * Saved TCF settings, if anyone saved them yet.
     *
     * @return HasOne<TcfSetting, $this>
     */
    public function tcfSetting(): HasOne
    {
        return $this->hasOne(TcfSetting::class);
    }

    /**
     * @return HasOne<InstallCheck, $this>
     */
    public function installCheck(): HasOne
    {
        return $this->hasOne(InstallCheck::class);
    }

    /**
     * The latest banner experiment, whatever its status.
     *
     * @return HasOne<Experiment, $this>
     */
    public function experiment(): HasOne
    {
        return $this->hasOne(Experiment::class)->latestOfMany();
    }

    /**
     * The experiment the next publish runs: started and not stopped.
     *
     * @return HasOne<Experiment, $this>
     */
    public function runningExperiment(): HasOne
    {
        return $this->hasOne(Experiment::class)->whereNotNull('started_at')->whereNull('stopped_at');
    }

    /**
     * The publish waiting for the client's approval, if any.
     *
     * @return HasOne<Publication, $this>
     */
    public function pendingPublication(): HasOne
    {
        return $this->hasOne(Publication::class)->where('status', PublicationStatus::Pending)->latestOfMany();
    }
}
