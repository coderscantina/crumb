<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Validation\ValidationException;

/**
 * The script templates in resources/catalog/scripts: one file per tag a
 * project can have crumb host, taken from the vendor's own documentation
 * (`source`). A template belongs to a catalogue service, which gives it its
 * category, hosts, cookies and Consent Mode signals, and names the
 * parameters an agency fills, such as a measurement ID. Rendering puts the
 * parameters into the template's scripts and returns the config's
 * `$defs/ManagedScript` entries.
 *
 * A parameter's pattern is all that stands between a value and the code a
 * visitor's browser runs, so every pattern is anchored and admits no quote,
 * backslash, angle bracket or whitespace; tests/Feature/ManagedScript
 * checks that for every shipped template.
 *
 * @phpstan-type Parameter array{key: string, label: string, pattern: string, example: string, default?: string}
 * @phpstan-type Script array{src?: string, inline?: string, attributes?: array<string, string>}
 * @phpstan-type Template array{
 *     key: string,
 *     name: string,
 *     service: string,
 *     source: string,
 *     note?: string,
 *     parameters: array<int, Parameter>,
 *     scripts: array<int, Script>,
 * }
 */
#[Singleton]
final class ScriptTemplates
{
    /** @var array<string, Template>|null */
    private ?array $templates = null;

    /**
     * @return array<string, Template>
     */
    public function all(): array
    {
        if ($this->templates !== null) {
            return $this->templates;
        }

        $templates = [];

        foreach (glob(resource_path('catalog/scripts/*.json')) ?: [] as $file) {
            /** @var Template $template */
            $template = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $templates[$template['key']] = $template;
        }

        ksort($templates);

        return $this->templates = $templates;
    }

    /**
     * @return Template|null
     */
    public function find(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * The parameters that do not fit the template: one that is missing or
     * does not match its pattern, and any the template does not name.
     *
     * @param  Template  $template
     * @param  array<array-key, mixed>  $parameters
     * @return array<int, string> parameter keys
     */
    public function invalid(array $template, array $parameters): array
    {
        $known = array_column($template['parameters'], 'pattern', 'key');
        $invalid = array_keys(array_diff_key($parameters, $known));

        foreach ($known as $key => $pattern) {
            $value = $parameters[$key] ?? null;

            if (! is_string($value) || preg_match('/'.str_replace('/', '\/', $pattern).'/D', $value) !== 1) {
                $invalid[] = $key;
            }
        }

        return array_map(strval(...), $invalid);
    }

    /**
     * Fails validation with one message per parameter that does not fit.
     *
     * @param  Template  $template
     * @param  array<array-key, mixed>  $parameters
     */
    public function check(array $template, array $parameters): void
    {
        $examples = array_column($template['parameters'], 'example', 'key');
        $messages = [];

        foreach ($this->invalid($template, $parameters) as $key) {
            $messages["parameters.{$key}"] = isset($examples[$key])
                ? __('projects.scripts.parameter', ['example' => $examples[$key]])
                : __('projects.scripts.unknownParameter');
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * The template's scripts for one service of a project, as the published
     * config lists them. The parameters must have passed invalid().
     *
     * @param  Template  $template
     * @param  array<string, string>  $parameters
     * @return array<int, array{service: string, src?: string, inline?: string, attributes?: array<string, string>}>
     */
    public function render(array $template, array $parameters, string $service): array
    {
        $placeholders = [];
        foreach ($parameters as $key => $value) {
            $placeholders['{{'.$key.'}}'] = $value;
        }
        $fill = fn (string $text): string => strtr($text, $placeholders);

        return array_map(fn (array $script): array => [
            'service' => $service,
            ...(isset($script['src']) ? ['src' => $fill($script['src'])] : []),
            ...(isset($script['inline']) ? ['inline' => $fill($script['inline'])] : []),
            ...(isset($script['attributes']) ? ['attributes' => array_map($fill, $script['attributes'])] : []),
        ], $template['scripts']);
    }
}
