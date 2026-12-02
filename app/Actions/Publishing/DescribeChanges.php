<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Data\PublishChangeData;
use App\Data\PublishDiffData;
use App\Enums\PublishChangeType as Type;
use stdClass;

/**
 * What differs between two publishes of a project, as the list a person
 * reads before publishing or approving: services, the tags crumb loads,
 * categories, texts per language, links, shared consent, the look, the
 * policy, TCF and a banner experiment starting or ending. Both
 * sides are a config with its locale files (`$defs/Config`,
 * `$defs/LocaleFile`), compiled or as a publication row keeps them.
 *
 * Names are taken from the default language's locale file, because that is
 * what visitors read. A TCF project's vendor texts are not compared one by
 * one; the vendor selection stands for them. The changes marked `asksAgain`
 * are the ones Compiled::scopeChangedFrom() counts. A service whose
 * catalogue version went up (`$beforeCatalog`, `$afterCatalog`: service key
 * => version, as a publication keeps them) and that changed is described as
 * updated to that version.
 *
 * @phpstan-type Document array<string, mixed>
 */
final readonly class DescribeChanges
{
    /**
     * @param  array<string, string>  $beforeCatalog
     * @param  array<string, string>  $afterCatalog
     * @return array<int, PublishChangeData>
     */
    public function execute(stdClass $beforeConfig, stdClass $beforeLocales, stdClass $afterConfig, stdClass $afterLocales, array $beforeCatalog = [], array $afterCatalog = []): array
    {
        $before = self::plain($beforeConfig);
        $after = self::plain($afterConfig);
        $was = self::plain($beforeLocales);
        $now = self::plain($afterLocales);
        $oldTexts = $was[$before['locales']['default']] ?? [];
        $newTexts = $now[$after['locales']['default']] ?? [];

        return [
            ...$this->services($before, $after, $oldTexts, $newTexts, $beforeCatalog, $afterCatalog),
            ...$this->scripts($before, $after, $oldTexts, $newTexts),
            ...$this->categories($before, $after, $oldTexts, $newTexts),
            ...$this->locales($before, $after, $was, $now),
            ...(($before['cookieDomain'] ?? null) !== ($after['cookieDomain'] ?? null)
                ? [new PublishChangeData(Type::SharedConsent, from: $before['cookieDomain'] ?? null, to: $after['cookieDomain'] ?? null)]
                : []),
            ...$this->look($before['theme'], $after['theme']),
            ...$this->policy($before['policy'], $after['policy']),
            ...(($before['consentMode'] ?? 'basic') !== ($after['consentMode'] ?? 'basic')
                ? [new PublishChangeData(Type::ConsentMode, from: $before['consentMode'] ?? 'basic', to: $after['consentMode'] ?? 'basic')]
                : []),
            ...$this->tcf($before['tcf'] ?? null, $after['tcf'] ?? null),
            ...$this->experiment($before['experiment'] ?? null, $after['experiment'] ?? null),
        ];
    }

    /**
     * An experiment ends when the published one is gone or replaced, and
     * starts when the new config runs one the old did not.
     *
     * @param  Document|null  $before
     * @param  Document|null  $after
     * @return array<int, PublishChangeData>
     */
    private function experiment(?array $before, ?array $after): array
    {
        if (($before['id'] ?? null) === ($after['id'] ?? null)) {
            return [];
        }

        return [
            ...($before === null ? [] : [new PublishChangeData(Type::ExperimentStopped)]),
            ...($after === null ? [] : [new PublishChangeData(Type::ExperimentStarted, count: $after['split'])]),
        ];
    }

    /**
     * Whether two publishes are the same files, apart from the version
     * stamps a written config carries.
     */
    public function same(stdClass $beforeConfig, stdClass $beforeLocales, stdClass $afterConfig, stdClass $afterLocales): bool
    {
        $unstamped = function (stdClass $config): array {
            $plain = self::plain($config);
            unset($plain['version'], $plain['scopeVersion'], $plain['locales']['base'], $plain['experiment']['since']);

            return $plain;
        };

        return self::canonical($unstamped($beforeConfig)) === self::canonical($unstamped($afterConfig))
            && self::canonical(self::plain($beforeLocales)) === self::canonical(self::plain($afterLocales));
    }

    /**
     * @param  Document  $before
     * @param  Document  $after
     * @param  Document  $oldTexts
     * @param  Document  $newTexts
     * @param  array<string, string>  $beforeCatalog
     * @param  array<string, string>  $afterCatalog
     * @return array<int, PublishChangeData>
     */
    private function services(array $before, array $after, array $oldTexts, array $newTexts, array $beforeCatalog, array $afterCatalog): array
    {
        $was = array_column($before['services'], null, 'key');
        $now = array_column($after['services'], null, 'key');
        $changes = [];

        foreach ($now as $key => $service) {
            $name = $newTexts['services'][$key]['name'] ?? $key;
            $old = $was[$key] ?? null;

            if ($old === null) {
                $changes[] = new PublishChangeData(Type::ServiceAdded, (string) $key, $name, to: $service['category'], asksAgain: true);
            } elseif ($old['category'] !== $service['category']) {
                $changes[] = new PublishChangeData(Type::ServiceMoved, (string) $key, $name, from: $old['category'], to: $service['category'], asksAgain: true);
            } elseif (self::canonical($old) !== self::canonical($service) || self::canonical($this->about($oldTexts, (string) $key)) !== self::canonical($this->about($newTexts, (string) $key))) {
                $updated = isset($beforeCatalog[$key], $afterCatalog[$key]) && version_compare($afterCatalog[$key], $beforeCatalog[$key], '>');
                // A move to `load: tcf` changes the consent scope, a move back does not (consent model, terms).
                $changes[] = new PublishChangeData($updated ? Type::ServiceUpdated : Type::ServiceChanged, (string) $key, $name, to: $updated ? $afterCatalog[$key] : null, asksAgain: ($old['load'] ?? 'category') !== 'tcf' && ($service['load'] ?? 'category') === 'tcf');
            }
        }

        foreach (array_diff_key($was, $now) as $key => $service) {
            $changes[] = new PublishChangeData(Type::ServiceRemoved, (string) $key, $oldTexts['services'][$key]['name'] ?? (string) $key, from: $service['category']);
        }

        return $changes;
    }

    /**
     * A service's name, vendor and privacy policy link; its description counts as a text.
     *
     * @param  Document  $texts
     * @return array<string, mixed>
     */
    private function about(array $texts, string $key): array
    {
        $service = $texts['services'][$key] ?? [];
        unset($service['description']);

        return $service;
    }

    /**
     * @param  Document  $before
     * @param  Document  $after
     * @param  Document  $oldTexts
     * @param  Document  $newTexts
     * @return array<int, PublishChangeData>
     */
    private function scripts(array $before, array $after, array $oldTexts, array $newTexts): array
    {
        $byService = function (array $config): array {
            $groups = [];
            foreach ($config['scripts'] ?? [] as $script) {
                $groups[$script['service']][] = $script;
            }

            return array_map(self::canonical(...), $groups);
        };
        $was = $byService($before);
        $now = $byService($after);
        $changes = [];

        foreach ($now as $key => $scripts) {
            $old = $was[$key] ?? null;

            if ($old !== $scripts) {
                $changes[] = new PublishChangeData($old === null ? Type::ScriptAdded : Type::ScriptChanged, (string) $key, $newTexts['services'][$key]['name'] ?? (string) $key);
            }
        }

        foreach (array_keys(array_diff_key($was, $now)) as $key) {
            $changes[] = new PublishChangeData(Type::ScriptRemoved, (string) $key, $oldTexts['services'][$key]['name'] ?? $newTexts['services'][$key]['name'] ?? (string) $key);
        }

        return $changes;
    }

    /**
     * @param  Document  $before
     * @param  Document  $after
     * @param  Document  $oldTexts
     * @param  Document  $newTexts
     * @return array<int, PublishChangeData>
     */
    private function categories(array $before, array $after, array $oldTexts, array $newTexts): array
    {
        $was = array_column($before['categories'], 'preselected', 'key');
        $now = array_column($after['categories'], 'preselected', 'key');
        $changes = [];

        foreach ($now as $key => $preselected) {
            $name = $newTexts['categories'][$key]['name'] ?? (string) $key;

            if (! isset($was[$key])) {
                $changes[] = new PublishChangeData(Type::CategoryAdded, (string) $key, $name, asksAgain: true);
            } elseif ($was[$key] !== $preselected) {
                $changes[] = new PublishChangeData(Type::CategoryPreselected, (string) $key, $name, to: $preselected ? 'on' : 'off');
            }
        }

        foreach (array_keys(array_diff_key($was, $now)) as $key) {
            $changes[] = new PublishChangeData(Type::CategoryRemoved, (string) $key, $oldTexts['categories'][$key]['name'] ?? (string) $key);
        }

        return $changes;
    }

    /**
     * Languages offered, the default one, the two links with their old and
     * new destination, and per language kept which texts read differently.
     *
     * @param  Document  $before
     * @param  Document  $after
     * @param  Document  $was
     * @param  Document  $now
     * @return array<int, PublishChangeData>
     */
    private function locales(array $before, array $after, array $was, array $now): array
    {
        $old = $before['locales']['available'];
        $new = $after['locales']['available'];
        $changes = [];

        foreach (array_intersect($new, $old) as $locale) {
            $wasTexts = $this->texts($was[$locale] ?? [], $now[$locale] ?? []);
            $nowTexts = $this->texts($now[$locale] ?? [], $was[$locale] ?? []);
            $diffs = [];

            foreach (array_keys(array_diff_assoc($nowTexts, $wasTexts)) as $path) {
                $diffs[] = new PublishDiffData($path, $wasTexts[$path] ?? null, $nowTexts[$path], $this->owner($now[$locale] ?? [], $path));
            }

            if ($diffs !== []) {
                $changes[] = new PublishChangeData(Type::Texts, $locale, count: count($diffs), diffs: $diffs);
            }
        }

        foreach (array_diff($new, $old) as $locale) {
            $changes[] = new PublishChangeData(Type::LocaleAdded, $locale);
        }

        foreach (array_diff($old, $new) as $locale) {
            $changes[] = new PublishChangeData(Type::LocaleRemoved, $locale);
        }

        if ($before['locales']['default'] !== $after['locales']['default']) {
            $changes[] = new PublishChangeData(Type::DefaultLocale, from: $before['locales']['default'], to: $after['locales']['default']);
        }

        $oldLinks = $was[$before['locales']['default']]['links'] ?? [];
        $newLinks = $now[$after['locales']['default']]['links'] ?? [];
        $diffs = [];
        foreach (['privacyPolicy', 'imprint', 'group'] as $link) {
            if (($oldLinks[$link] ?? null) !== ($newLinks[$link] ?? null)) {
                $diffs[] = new PublishDiffData($link, $oldLinks[$link] ?? null, $newLinks[$link] ?? null);
            }
        }
        if ($diffs !== []) {
            $changes[] = new PublishChangeData(Type::Links, diffs: $diffs);
        }

        return $changes;
    }

    /**
     * The texts of one locale file by path: the banner's, and the names and
     * descriptions of the categories and services the other side has too. A
     * text that only one side has belongs to an added or removed service.
     *
     * @param  Document  $file
     * @param  Document  $other
     * @return array<string, string>
     */
    private function texts(array $file, array $other): array
    {
        $texts = [];

        foreach ($file['banner'] ?? [] as $key => $text) {
            $texts["banner.{$key}"] = (string) $text;
        }

        foreach (array_intersect_key($file['categories'] ?? [], $other['categories'] ?? []) as $key => $category) {
            $texts["categories.{$key}.name"] = (string) $category['name'];
            $texts["categories.{$key}.description"] = (string) $category['description'];
        }

        foreach (array_intersect_key($file['services'] ?? [], $other['services'] ?? []) as $key => $service) {
            $texts["services.{$key}.description"] = (string) $service['description'];
        }

        return $texts;
    }

    /**
     * The category or service a text path belongs to, by the name the same
     * locale file gives it; null for the banner's own texts.
     *
     * @param  Document  $file
     */
    private function owner(array $file, string $path): ?string
    {
        [$group, $key] = explode('.', $path) + [1 => ''];

        return in_array($group, ['categories', 'services'], true) ? ($file[$group][$key]['name'] ?? $key) : null;
    }

    /**
     * @param  Document  $before
     * @param  Document  $after
     * @return array<int, PublishChangeData>
     */
    private function look(array $before, array $after): array
    {
        $changes = [];

        if ($before['layout'] !== $after['layout']) {
            $changes[] = new PublishChangeData(Type::Layout, from: $before['layout'], to: $after['layout']);
        } elseif ($before['position'] !== $after['position']) {
            $changes[] = new PublishChangeData(Type::Position, from: $before['position'], to: $after['position']);
        }

        if (self::canonical($before['tokens']) !== self::canonical($after['tokens']) || $before['css'] !== $after['css']) {
            $changes[] = new PublishChangeData(Type::Look);
        }

        if (($before['settingsButton'] ?? null) !== ($after['settingsButton'] ?? null)) {
            $changes[] = new PublishChangeData(Type::SettingsButton, from: $before['settingsButton'] ?? null, to: $after['settingsButton'] ?? null);
        }

        $margin = $after['settingsButtonMargin'] ?? null;
        if (isset($after['settingsButton']) && ($before['settingsButtonMargin'] ?? null) !== $margin) {
            $changes[] = new PublishChangeData(Type::SettingsButtonMargin, key: $after['settingsButton'], to: is_array($margin) ? implode(',', $margin) : null);
        }

        $icon = $after['settingsButtonIcon'] ?? 'crumb';
        // A TCF project publishes an icon without a button too: the runtime shows one anyway.
        if (isset($before['settingsButton']) === isset($after['settingsButton']) && ($before['settingsButtonIcon'] ?? 'crumb') !== $icon) {
            $changes[] = new PublishChangeData(Type::SettingsButtonIcon, to: $icon);
        }

        if (($before['languageSwitcher'] ?? false) !== ($after['languageSwitcher'] ?? false)) {
            $changes[] = new PublishChangeData(Type::LanguageSwitcher, to: ($after['languageSwitcher'] ?? false) ? 'on' : null);
        }

        if (($before['serviceSwitches'] ?? true) !== ($after['serviceSwitches'] ?? true)) {
            $changes[] = new PublishChangeData(Type::ServiceSwitches, to: ($after['serviceSwitches'] ?? true) ? 'on' : null);
        }

        return $changes;
    }

    /**
     * @param  Document  $before
     * @param  Document  $after
     * @return array<int, PublishChangeData>
     */
    private function policy(array $before, array $after): array
    {
        $changes = [];

        if ($before['default'] !== $after['default']) {
            $changes[] = new PublishChangeData(Type::PolicyDefault, from: $before['default'], to: $after['default']);
        }

        $regions = count(array_diff_assoc($after['regions'], $before['regions']) + array_diff_assoc($before['regions'], $after['regions']));
        if ($regions > 0) {
            $changes[] = new PublishChangeData(Type::PolicyRegions, count: $regions);
        }

        if ($before['reaskAfterRejectDays'] !== $after['reaskAfterRejectDays']) {
            $changes[] = new PublishChangeData(Type::PolicyReask, from: (string) $before['reaskAfterRejectDays'], to: (string) $after['reaskAfterRejectDays']);
        }

        // Absent means the consent model's 365 days.
        [$was, $now] = [$before['reaskAfterAcceptDays'] ?? 365, $after['reaskAfterAcceptDays'] ?? 365];
        if ($was !== $now) {
            $changes[] = new PublishChangeData(Type::PolicyReaskAccept, from: (string) $was, to: (string) $now);
        }

        return $changes;
    }

    /**
     * @param  Document|null  $before
     * @param  Document|null  $after
     * @return array<int, PublishChangeData>
     */
    private function tcf(?array $before, ?array $after): array
    {
        if ($before === null || $after === null) {
            return match (true) {
                $after !== null => [new PublishChangeData(Type::TcfOn, asksAgain: true)],
                $before !== null => [new PublishChangeData(Type::TcfOff)],
                default => [],
            };
        }

        $changes = [];
        foreach ([[Type::TcfVendors, 'vendors'], [Type::TcfAtps, 'atps']] as [$type, $key]) {
            $added = array_diff($after[$key] ?? [], $before[$key] ?? []);
            $count = count($added) + count(array_diff($before[$key] ?? [], $after[$key] ?? []));
            if ($count > 0) {
                $changes[] = new PublishChangeData($type, count: $count, asksAgain: $added !== []);
            }
        }

        $restrictions = [$before['requireConsentPurposes'] ?? [], $after['requireConsentPurposes'] ?? []];
        if ($restrictions[0] !== $restrictions[1]) {
            $changes[] = new PublishChangeData(Type::TcfRestrictions, from: implode(', ', $restrictions[0]), to: implode(', ', $restrictions[1]), asksAgain: true);
        }

        return $changes;
    }

    /**
     * @return Document
     */
    private static function plain(stdClass $document): array
    {
        $plain = json_decode(json_encode($document, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return is_array($plain) ? $plain : [];
    }

    /** JSON with every map's keys sorted: MySQL's JSON type keeps no key order. */
    private static function canonical(mixed $value): string
    {
        $sort = function (mixed $node) use (&$sort): mixed {
            if (! is_array($node)) {
                return $node;
            }
            if (! array_is_list($node)) {
                ksort($node);
            }

            return array_map($sort, $node);
        };

        return json_encode($sort($value), JSON_THROW_ON_ERROR);
    }
}
