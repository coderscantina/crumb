<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\PublicationStatus;
use App\Models\Project;
use App\Models\Publication;
use App\Support\RuntimeBuild;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Throwable;

/**
 * Writes a publication's files to the publish disk and makes it the live
 * version (decision 0004, packages/runtime/README.md):
 *
 *   l/<key>.v<N>/<locale>.json   texts, CORS-readable, cached forever; during
 *                                a banner experiment also b/<locale>.json
 *   crumb-ui.<hash>.js           the runtime's UI chunk, cached forever
 *   crumb-tcf.<hash>.js          the TCF layers, on TCF projects, cached forever
 *   crumb-cookies.<hash>.js      the cookie information a privacy policy page
 *                                embeds, cached forever
 *   p_<key>.v<N>.js              the config inlined before the loader (and on
 *                                TCF projects the TCF core, which is
 *                                __tcfapi itself, and during a banner
 *                                experiment its variant pick between them;
 *                                with Microsoft UET services the UET code
 *                                after it), cached forever
 *   p_<key>.js                   the pointer sites embed, short-lived
 *
 * The version is always raised; the scope version only when visitors must be
 * asked again: something they were not asked about is new, or the person who
 * published said so with a reason (0028). A version number whose project file already exists is never
 * written twice, since browsers and CDNs keep it forever: a publish that
 * wrote files and then failed to commit leaves a gap, not a changed file.
 *
 * The pointer moves only once the publication's row has committed, so it
 * never names a version the beacon endpoint does not know. Publishes of one
 * project wait for each other on the project's row, and the pointer always
 * copies the newest committed version under a lock, so two publishes that
 * commit close together cannot leave the older one live. A pointer that
 * failed to move is reported and moved by `publish:pointers`.
 *
 * A system publication can keep the runtime an earlier version was published
 * with (`runtimeOf`): its chunks are on the disk already, so only the config
 * before it changes.
 */
final readonly class WritePublication
{
    public const string IMMUTABLE = 'public, max-age=31536000, immutable';

    /**
     * How long past its max-age a browser may still run its copy of the
     * pointer while it fetches the new one, so a returning visitor's page
     * never waits for it: one day.
     */
    private const int POINTER_STALE = 86400;

    public function __construct(private RuntimeBuild $runtime) {}

    /**
     * @param  string|null  $runtimeSource  what follows the config in an earlier project file (`runtimeOf`), instead of the installed build
     */
    public function execute(Project $project, Publication $publication, Compiled $compiled, ?string $runtimeSource = null): Publication
    {
        $disk = Storage::disk((string) config('crumb.publish.disk'));
        // A locking read sees the newest committed rows, also inside a
        // transaction whose snapshot is older.
        Project::query()->whereKey($project->id)->lockForUpdate()->value('id');
        $live = $project->livePublication()->lockForUpdate()->first();

        $version = ($live->config_version ?? 0) + 1;
        while ($disk->exists(self::projectFile($project, $version))) {
            $version++;
        }

        $asksAgain = $publication->ask_again_reason !== null || $compiled->scopeChangedFrom($live?->scope);
        $scopeVersion = $asksAgain ? ($live->scope_version ?? 0) + 1 : (int) $live?->scope_version;
        $base = Project::publishUrl()."/l/{$project->key}.v{$version}/";
        $config = Compiled::stamp($compiled->config, $version, $scopeVersion, $base);

        // An experiment runs from its first published version on; visitors
        // who chose before that keep the main banner (decision 0024).
        if (isset($config->experiment)) {
            $config->experiment->since = $live?->experiment_id === $config->experiment->id ? $live->config->experiment->since : $version;
        }

        /** @var stdClass $file */
        foreach ((array) $compiled->locales as $locale => $file) {
            $this->put($disk, "l/{$project->key}.v{$version}/{$locale}.json", Compiled::json($file), 'application/json; charset=utf-8', self::IMMUTABLE);
        }

        $tcf = isset($config->tcf);
        if ($runtimeSource === null) {
            $ui = $this->runtime->uiFile();
            if (! $disk->exists($ui)) {
                $this->put($disk, $ui, $this->runtime->ui(), 'text/javascript; charset=utf-8', self::IMMUTABLE);
            }

            // Every project's loader names it, and any page of the site may embed the cookie information.
            $cookies = $this->runtime->cookiesFile();
            if (! $disk->exists($cookies)) {
                $this->put($disk, $cookies, $this->runtime->cookies(), 'text/javascript; charset=utf-8', self::IMMUTABLE);
            }

            // Loaded once a visitor chose, where the theme or TCF asks for the button.
            $button = $this->runtime->buttonFile();
            if (! $disk->exists($button)) {
                $this->put($disk, $button, $this->runtime->button(), 'text/javascript; charset=utf-8', self::IMMUTABLE);
            }

            if ($tcf && ! $disk->exists($this->runtime->tcfFile())) {
                $this->put($disk, $this->runtime->tcfFile(), $this->runtime->tcf(), 'text/javascript; charset=utf-8', self::IMMUTABLE);
            }

            $runtimeSource = $this->runtimeFor($config);
        }

        $source = self::projectSource($config, $runtimeSource);
        $this->put($disk, self::projectFile($project, $version), $source, 'text/javascript; charset=utf-8', self::IMMUTABLE);

        $publication->status = PublicationStatus::Published;
        $publication->config_version = $version;
        $publication->scope_version = $scopeVersion;
        $publication->config = $config;
        $publication->locales = $compiled->locales;
        $publication->scope = $compiled->scope;
        $publication->experiment_id = $config->experiment->id ?? null;
        $publication->published_at = now();
        $publication->save();

        DB::afterCommit(function () use ($project): void {
            try {
                $this->point($project);
            } catch (Throwable $e) {
                report($e);
            }
        });

        return $publication;
    }

    /**
     * Points `p_<key>.js` at the project's newest committed version. The
     * pointer is the project file itself, not a redirect: a static host or a
     * bucket cannot redirect, and the tag that loads it must run
     * synchronously before any tag it controls.
     *
     * @return int|null the version it points at, null without one
     */
    public function point(Project $project): ?int
    {
        return Cache::lock("crumb:pointer:{$project->id}", 30)->block(10, function () use ($project): ?int {
            $disk = Storage::disk((string) config('crumb.publish.disk'));
            $version = $project->livePublication()->first()?->config_version;
            $source = is_int($version) ? $disk->get(self::projectFile($project, $version)) : null;

            if (! is_int($version) || $source === null) {
                return null;
            }

            $this->put($disk, "p_{$project->key}.js", $source, 'text/javascript; charset=utf-8', 'public, max-age='.(int) config('crumb.publish.pointer_max_age').', stale-while-revalidate='.self::POINTER_STALE);

            return $version;
        });
    }

    /** What the installed build puts after the config in a project's file. It names the build's chunks, so it changes with any of them. */
    public function runtimeFor(stdClass $config): string
    {
        return (isset($config->tcf) ? $this->runtime->tcfStub()."\n" : '')
            .(isset($config->experiment) ? $this->runtime->experiment()."\n" : '')
            .$this->runtime->loader($config)
            .(isset($config->uet) ? "\n".$this->runtime->uet() : '');
    }

    /** `p_<key>.v<N>.js`: the same shape as the runtime's own projectFile(). */
    public static function projectSource(stdClass $config, string $loader): string
    {
        return 'self.crumbConfig='.Compiled::json($config).";\n".$loader;
    }

    /**
     * The runtime version `$version` of the project was published with: what
     * follows the config in its project file. Null when the file is gone.
     */
    public static function runtimeOf(Project $project, int $version): ?string
    {
        $source = Storage::disk((string) config('crumb.publish.disk'))->get(self::projectFile($project, $version));
        $end = $source !== null && str_starts_with($source, 'self.crumbConfig=') ? strpos($source, ";\n") : false;

        return $end !== false ? substr((string) $source, $end + 2) : null;
    }

    private static function projectFile(Project $project, int $version): string
    {
        return "p_{$project->key}.v{$version}.js";
    }

    private function put(Filesystem $disk, string $path, string $contents, string $type, string $cache): void
    {
        // S3 reads these as object metadata; the local disk ignores them and
        // public/crumb/.htaccess sets the same headers.
        $disk->put($path, $contents, ['visibility' => 'public', 'ContentType' => $type, 'CacheControl' => $cache]);
    }
}
