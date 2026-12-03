<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsentMode;
use App\Enums\GoogleConsentMode;
use App\Enums\PublicationStatus;
use App\Enums\ScanStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTeam;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
 * A test environment (0026) is a project of its own below production, with
 * its own key, settings, publications and records. Lists, counts and the
 * dashboard read production only (`production()`).
 *
 * @property string $id
 * @property string $team_id
 * @property string $client_id
 * @property string|null $parent_id production, on a test environment (0026)
 * @property string|null $environment a test environment's name, null on production
 * @property Carbon|null $promoted_at when a test environment last went to production
 * @property string $key
 * @property string $name
 * @property array<int, string> $domains
 * @property string $default_locale
 * @property array<int, string> $locales
 * @property string|null $privacy_policy_url
 * @property string|null $imprint_url
 * @property string|null $cookie_domain the registrable domain whose subdomains share one consent (0021)
 * @property string|null $group_url on TCF projects with a cookie domain, the page about that group of sites (0023)
 * @property ConsentMode $policy_default
 * @property array<string, string> $policy_regions region => mode
 * @property int $reask_after_reject_days
 * @property int|null $reask_after_accept_days null: the consent model's 365 days
 * @property GoogleConsentMode $consent_mode
 * @property array{layout: string, position: string, tokens: array<string, string>, css: string, settingsButton?: string, settingsButtonMargin?: array{int, int}, settingsButtonIcon?: string, languageSwitcher?: true, serviceSwitches?: false} $theme
 * @property array<string, array<string, string>> $texts locale => text path => override
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'client_id', 'name', 'domains', 'default_locale', 'locales', 'privacy_policy_url', 'imprint_url', 'cookie_domain', 'group_url',
    'policy_default', 'policy_regions', 'reask_after_reject_days', 'reask_after_accept_days', 'consent_mode', 'theme', 'texts',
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

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'parent_id' => null,
        'environment' => null,
        'promoted_at' => null,
        'domains' => '[]',
        'locales' => '[]',
        'policy_default' => 'opt-in',
        'policy_regions' => '{}',
        'reask_after_reject_days' => self::REASK_DAYS,
        'consent_mode' => 'basic',
        'theme' => '{"layout":"box","position":"bottom-right","tokens":{},"css":""}',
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
            'reask_after_accept_days' => 'integer',
            'consent_mode' => GoogleConsentMode::class,
            'theme' => 'array',
            'texts' => 'array',
            'promoted_at' => 'datetime',
        ];
    }

    /**
     * Production rows only: what lists, counts and the dashboard show.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function production(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /** Whether this is a test environment rather than production. */
    public function isTest(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * Production, on a test environment.
     *
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * The test environments below production, by name.
     *
     * @return HasMany<self, $this>
     */
    public function environments(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('environment')->orderBy('id');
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
     * Service key => catalogue version of its services from the catalogue,
     * as a publication keeps them for the publish review.
     *
     * @return array<string, string>
     */
    public function catalogVersions(): array
    {
        /** @var array<string, string> */
        return $this->services->whereNotNull('catalog_version')->pluck('catalog_version', 'key')->sortKeys()->all();
    }

    /**
     * @return HasMany<ManagedScript, $this>
     */
    public function managedScripts(): HasMany
    {
        return $this->hasMany(ManagedScript::class)->orderBy('id');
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
     * The last scan that ended, done or failed.
     *
     * @return HasOne<Scan, $this>
     */
    public function lastScan(): HasOne
    {
        return $this->hasOne(Scan::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereIn('status', [ScanStatus::Done, ScanStatus::Failed]));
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
     * The publish waiting for the client's approval, if any, also when crumb
     * published by itself since.
     *
     * @return HasOne<Publication, $this>
     */
    public function pendingPublication(): HasOne
    {
        return $this->hasOne(Publication::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', PublicationStatus::Pending));
    }
}
