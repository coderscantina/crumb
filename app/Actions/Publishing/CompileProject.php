<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\Tcf\CompiledTcf;
use App\Actions\Tcf\CompileTcf;
use App\Enums\ConsentMode;
use App\Enums\GoogleConsentMode;
use App\Enums\ServiceLoad;
use App\Models\Category;
use App\Models\ManagedScript;
use App\Models\Project;
use App\Models\Service;
use App\Support\LocaleSources;
use App\Support\ScriptTemplates;
use App\Support\ServiceCatalog;
use App\Support\Theme;

/**
 * Turns a project's rows into the published config and one locale file per
 * locale (docs/contracts/schema.v1.json, `$defs/Config` and
 * `$defs/LocaleFile`). Texts are the shipped sources with the project's
 * overrides on top. Managed scripts are rendered from their templates into
 * the config's `scripts`. The same compile feeds the admin preview and a
 * publish, so what the preview shows is what gets published.
 */
final readonly class CompileProject
{
    /** The catalogue key and the script template key of Microsoft Advertising UET. */
    private const string UET = 'microsoft-ads';

    public function __construct(
        private LocaleSources $sources,
        private CompileTcf $compileTcf,
        private ScriptTemplates $templates,
        private ServiceCatalog $catalog,
    ) {}

    public function execute(Project $project): Compiled
    {
        $project->loadMissing(['categories', 'services.category', 'managedScripts.service', 'tcfSetting', 'runningExperiment']);
        $categories = $project->categories;
        $services = $project->services;
        $tcf = $this->compileTcf->execute($project);
        $problems = is_string($tcf) ? [$tcf] : [];
        $tcf = $tcf instanceof CompiledTcf ? $tcf : null;
        // `load: tcf` needs a vendor in a TCF config (schema); otherwise the service waits for its category.
        $governedByTcf = fn (Service $service): bool => $service->load === ServiceLoad::Tcf && (bool) $tcf?->hasVendor($service->tcf_vendor);

        $config = [
            'schema' => 1,
            'project' => $project->key,
            'version' => 1,
            'scopeVersion' => 1,
            'endpoint' => (string) config('crumb.endpoint'),
            'policy' => [
                // TCF traffic never uses opt-out behaviour (0023): every region is opt-in.
                'default' => $tcf !== null ? ConsentMode::OptIn->value : $project->policy_default->value,
                'regions' => (object) collect($project->policy_regions)->map(fn (string $mode): string => $tcf !== null ? ConsentMode::OptIn->value : $mode)->sortKeys()->all(),
                'reaskAfterRejectDays' => $project->reask_after_reject_days,
                // Optional in the schema: absent means 365 days.
                ...($project->reask_after_accept_days !== null ? ['reaskAfterAcceptDays' => $project->reask_after_accept_days] : []),
            ],
            'categories' => $categories->map(fn (Category $category): array => [
                'key' => $category->key,
                // Necessary always runs; the flag only reads as true there.
                'preselected' => $category->key === Category::NECESSARY || $category->preselected,
            ])->values()->all(),
            'services' => $services->map(fn (Service $service): array => [
                'key' => $service->key,
                'category' => $service->category->key,
                'hosts' => array_values($service->hosts),
                'cookies' => array_values($service->cookies),
                'storage' => array_values($service->storage),
                'consentMode' => array_values($service->consent_mode),
                'tcfVendor' => $tcf?->hasVendor($service->tcf_vendor) ? $service->tcf_vendor : null,
                ...($governedByTcf($service) ? ['load' => ServiceLoad::Tcf->value] : []),
            ])->values()->all(),
            'locales' => [
                'default' => $project->default_locale,
                'available' => array_values($project->locales),
                'base' => '',
            ],
            'theme' => [
                'layout' => $project->theme['layout'],
                'position' => $project->theme['position'],
                'tokens' => (object) collect(Theme::tokens($project->theme))->sortKeys()->all(),
                'css' => $project->theme['css'],
                // Optional in the schema: without them there is no settings button.
                ...Theme::publishedTrigger($project->theme, $tcf !== null),
                ...(($project->theme['languageSwitcher'] ?? false) ? ['languageSwitcher' => true] : []),
                ...(($project->theme['serviceSwitches'] ?? true) ? [] : ['serviceSwitches' => false]),
            ],
            'tcf' => $tcf?->config,
        ];

        // Optional in the schema: a project without managed scripts publishes the config it always did.
        $scripts = $this->scripts($project);
        if ($scripts !== []) {
            $config['scripts'] = $scripts;
        }

        // Optional too (0021). On a TCF project it makes the TC string
        // group-specific, and the banner links the page about the group (0023).
        // A test environment never shares production's consent (0026): no
        // shared cookie, and its choice stored under a name of its own.
        $cookieDomain = $project->isTest() ? null : $project->cookie_domain;
        if ($cookieDomain !== null) {
            $config['cookieDomain'] = $cookieDomain;
        }
        if ($project->isTest()) {
            $config['state'] = "crumb-{$project->key}";
        }

        // Optional too, absent means basic (0023).
        if ($project->consent_mode === GoogleConsentMode::Advanced) {
            $config['consentMode'] = GoogleConsentMode::Advanced->value;
            if ($services->contains(fn (Service $service): bool => $service->consent_mode !== [] && ! $this->isGoogleTag($service))) {
                $problems[] = 'projects.problems.consentModeAdvanced';
            }
        }

        // Optional too: with it the project file runs Microsoft UET Consent Mode.
        $uet = $this->uetServices($project);
        if ($uet !== []) {
            $config['uet'] = $uet;
        }

        // Decision 0024. `since` is stamped by WritePublication.
        $experiment = $project->runningExperiment;
        if ($experiment !== null) {
            $theme = $experiment->themeFor($project);
            unset($theme['settingsButtonIcon']);
            $theme = [...$theme, ...Theme::publishedTrigger($project->theme, $tcf !== null)];
            $config['experiment'] = [
                'id' => $experiment->id,
                'since' => 1,
                'split' => $experiment->split,
                'theme' => [...$theme, 'tokens' => (object) collect($theme['tokens'])->sortKeys()->all()],
            ];
        }

        if ($tcf !== null) {
            $problems = [...$problems, ...self::tcfProblems($project)];
            if ($services->contains(fn (Service $service): bool => $service->load === ServiceLoad::Tcf && ! $governedByTcf($service))) {
                $problems[] = 'projects.problems.tcfLoad';
            }
        }

        $locales = [];

        if ($project->privacy_policy_url === null) {
            $problems[] = 'projects.problems.privacyPolicy';
        }

        foreach ($project->locales as $locale) {
            // Variant b's texts are its first-layer overrides on top of the
            // project's, published as b/<locale>.json.
            $files = [$locale => []];
            if ($experiment !== null) {
                $files["b/{$locale}"] = $experiment->texts[$locale] ?? [];
            }

            foreach ($files as $name => $variant) {
                $locales[$name] = $this->localeFile($project, $locale, $variant);
                if ($tcf !== null) {
                    $locales[$name]['tcf'] = $tcf->locales[$locale];
                }

                if ($project->imprint_url === null && str_contains($locales[$name]['banner']['description'], '{imprint}')) {
                    $problems[] = 'projects.problems.imprint';
                }
            }
        }

        return new Compiled(
            config: Compiled::object($config),
            locales: Compiled::object((object) $locales),
            scope: [
                'categories' => $categories->pluck('key')->sort()->values()->all(),
                // A service governed by TCF runs after a reject too, which visitors must be told.
                'services' => $services->mapWithKeys(fn (Service $service): array => [$service->key => $service->category->key.($governedByTcf($service) ? Compiled::TCF_LOAD : '')])->sortKeys()->all(),
                'tcf' => $tcf?->scope(),
            ],
            problems: array_values(array_unique($problems)),
        );
    }

    /**
     * What a TCF project's banner must do that others need not, as publish
     * problems rather than silent changes, so the review names them: a modal
     * covering the page (controls catalogue pol 1), a way back to the
     * settings from every page (pol 31), primary buttons at 5:1 (pol 11),
     * and no custom CSS, which could hide what the catalogue audits.
     *
     * @return array<int, string>
     */
    private static function tcfProblems(Project $project): array
    {
        return array_keys(array_filter([
            'projects.problems.tcfLayout' => $project->theme['layout'] !== 'modal',
            'projects.problems.tcfSettingsButton' => Theme::trigger($project->theme) === [] && ! ($project->tcfSetting->resurface_link ?? false),
            'projects.problems.tcfContrast' => Theme::buttonContrast($project->theme) < Theme::TCF_BUTTON_CONTRAST,
            'projects.problems.tcfCss' => trim($project->theme['css']) !== '',
            'projects.problems.tcfGroupLink' => ! $project->isTest() && $project->cookie_domain !== null && $project->group_url === null,
        ]));
    }

    /**
     * A tag from a catalogue entry marked `google`: advanced Consent Mode
     * runs it before consent, which only Google tags answer with cookieless
     * pings. YouTube, Maps and reCAPTCHA are Google's but no such tags.
     */
    private function isGoogleTag(Service $service): bool
    {
        $entry = $service->catalog_key !== null ? $this->catalog->find($service->catalog_key) : null;

        return ($entry['google'] ?? false) === true;
    }

    /**
     * Keys of the services that run Microsoft UET: one loading from
     * bat.bing.com, the catalogue's Microsoft Advertising entry, or one with
     * its managed script.
     *
     * @return list<string>
     */
    private function uetServices(Project $project): array
    {
        $scripted = $project->managedScripts->where('template', self::UET)->pluck('service_id')->all();

        return $project->services
            ->filter(fn (Service $service): bool => $service->catalog_key === self::UET
                || in_array($service->id, $scripted, true)
                || array_intersect($service->hosts, ['bat.bing.com', '*.bing.com']) !== [])
            ->pluck('key')->values()->all();
    }

    /**
     * The project's managed scripts as `$defs/ManagedScript` entries, in the
     * order they were added. A script whose template is no longer shipped,
     * or whose stored parameters no longer fit it, is left out rather than
     * published half filled.
     *
     * @return array<int, array{service: string, src?: string, inline?: string, attributes?: array<string, string>}>
     */
    private function scripts(Project $project): array
    {
        return $project->managedScripts->flatMap(function (ManagedScript $script): array {
            $template = $this->templates->find($script->template);

            return $template === null || $this->templates->invalid($template, $script->parameters) !== []
                ? []
                : $this->templates->render($template, $script->parameters, $script->service->key);
        })->values()->all();
    }

    /**
     * @param  array<string, string>  $variant  variant b's first-layer overrides, on top of the project's
     * @return array{schema: int, locale: string, reviewed: bool, banner: array<string, string>, links: object, categories: object, services: object, tcf?: array<string, mixed>}
     */
    private function localeFile(Project $project, string $locale, array $variant = []): array
    {
        $source = $this->sources->get($locale);
        $overrides = [...$project->texts[$locale] ?? [], ...$variant];
        $text = fn (string $path, ?string $shipped): ?string => ($overrides[$path] ?? '') !== '' ? $overrides[$path] : $shipped;

        $banner = [];
        foreach (LocaleSources::BANNER_KEYS as $key) {
            $value = $text("banner.{$key}", $source['banner'][$key] ?? null);

            if ($value !== null) {
                $banner[$key] = $value;
            }
        }

        $categories = [];
        foreach ($project->categories as $category) {
            $shipped = $source['categories'][$category->key] ?? null;
            $categories[$category->key] = [
                'name' => (string) $text("categories.{$category->key}.name", $shipped['name'] ?? $category->name),
                'description' => (string) $text("categories.{$category->key}.description", $shipped['description'] ?? $category->description),
            ];
        }

        $services = [];
        foreach ($project->services as $service) {
            $shipped = $service->catalog_key !== null ? ($source['services'][$service->catalog_key]['description'] ?? null) : null;
            $services[$service->key] = [
                'name' => $service->name,
                'vendor' => $service->vendor,
                'description' => (string) $text("services.{$service->key}.description", $shipped ?? $service->description),
                'privacyPolicyUrl' => $service->privacy_policy_url,
            ];
        }

        return [
            'schema' => 1,
            'locale' => $locale,
            'reviewed' => $source['reviewed'],
            'banner' => $banner,
            'links' => (object) array_filter([
                'privacyPolicy' => $project->privacy_policy_url,
                'imprint' => $project->imprint_url,
                'group' => $project->group_url,
            ]),
            'categories' => (object) $categories,
            'services' => (object) $services,
        ];
    }
}
