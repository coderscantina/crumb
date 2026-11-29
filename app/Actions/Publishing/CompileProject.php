<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\Tcf\CompiledTcf;
use App\Actions\Tcf\CompileTcf;
use App\Models\Category;
use App\Models\Project;
use App\Models\Service;
use App\Support\LocaleSources;
use App\Support\Sharing;
use App\Support\Theme;

/**
 * Turns a project's rows into the published config and one locale file per
 * locale (docs/contracts/schema.v1.json, `$defs/Config` and
 * `$defs/LocaleFile`). Texts are the shipped sources with the project's
 * overrides on top. A running banner experiment adds `experiment` to the
 * config and a `<locale>.b` file per locale for variant b. The same compile
 * feeds the admin preview and a publish, so what the preview shows is what
 * gets published.
 */
final readonly class CompileProject
{
    public function __construct(
        private LocaleSources $sources,
        private CompileTcf $compileTcf,
    ) {}

    public function execute(Project $project): Compiled
    {
        $project->loadMissing(['categories', 'services.category', 'tcfSetting', 'runningExperiment']);
        $categories = $project->categories;
        $services = $project->services;
        $tcf = $this->compileTcf->execute($project);
        $problems = is_string($tcf) ? [$tcf] : [];
        $tcf = $tcf instanceof CompiledTcf ? $tcf : null;

        $config = [
            'schema' => 1,
            'project' => $project->key,
            'version' => 1,
            'scopeVersion' => 1,
            'endpoint' => (string) config('crumb.endpoint'),
            'policy' => [
                'default' => $project->policy_default->value,
                'regions' => (object) collect($project->policy_regions)->sortKeys()->all(),
                'reaskAfterRejectDays' => $project->reask_after_reject_days,
                'consentLifetimeDays' => $project->consent_lifetime_days,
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
                ...array_filter(['floatingButton' => $project->theme['floatingButton'] ?? null]),
            ],
            'sharing' => Sharing::config($project),
            'tcf' => $tcf?->config,
        ];

        // Optional in the schema: left out when the project shares nothing, so every page view loads fewer bytes.
        if ($config['sharing'] === null) {
            unset($config['sharing']);
        }

        // Decision 0017. `since` is stamped by WritePublication.
        $experiment = $project->runningExperiment;
        if ($experiment !== null) {
            $theme = $experiment->themeFor($project);
            $config['experiment'] = [
                'id' => $experiment->id,
                'since' => 1,
                'split' => $experiment->split,
                'theme' => [...$theme, 'tokens' => (object) collect($theme['tokens'])->sortKeys()->all()],
            ];
        }

        $locales = [];

        if ($project->privacy_policy_url === null) {
            $problems[] = 'projects.problems.privacyPolicy';
        }

        foreach ($project->locales as $locale) {
            // Variant b's texts are its first-layer overrides on top of the
            // project's, published as <locale>.b.json.
            $files = [$locale => []];
            if ($experiment !== null) {
                $files["{$locale}.b"] = $experiment->texts[$locale] ?? [];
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
                'services' => $services->mapWithKeys(fn (Service $service): array => [$service->key => $service->category->key])->sortKeys()->all(),
                'tcf' => $tcf?->scope(),
            ],
            problems: array_values(array_unique($problems)),
        );
    }

    /**
     * @param  array<string, string>  $variant  first-layer overrides of an experiment's variant b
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
            ]),
            'categories' => (object) $categories,
            'services' => (object) $services,
        ];
    }
}
