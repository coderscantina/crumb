<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use stdClass;

/**
 * The banner runtime as `bun run build` in packages/runtime wrote it: the
 * three loaders, one of which every project file carries, the UI chunk, the cookie
 * information chunk and the settings button chunk published beside the project files, and for TCF projects
 * the TCF core inlined into the project file before the loader and the TCF
 * layers chunk beside it, for projects running a banner experiment the
 * experiment code before the loader and for projects with Microsoft UET the
 * UET code after it (packages/runtime/README.md, publishing). The manifest
 * keys and method names `tcf` and `tcfStub` mean the layers and the core.
 *
 * @phpstan-type Manifest array{loader: string, loaderOptIn: string, loaderTcf: string, ui: string, tcf: string, cookies: string, button: string, tcfStub: string, experiment: string, uet: string}
 */
final class RuntimeBuild
{
    /** @var Manifest|null */
    private ?array $manifest = null;

    /**
     * The loader for a project's published config, without the code that
     * project can never reach: regions and GPC matter only where a visitor
     * may be in an opt-out region, and TCF projects are opt-in everywhere.
     * The same rule as `loaderFor` in packages/runtime/scripts/build.ts.
     */
    public function loader(stdClass $config): string
    {
        $modes = [$config->policy->default, ...array_values((array) $config->policy->regions)];

        return $this->read($this->manifest()[match (true) {
            isset($config->tcf) => 'loaderTcf',
            in_array('opt-out', $modes, true) => 'loader',
            default => 'loaderOptIn',
        }]);
    }

    /** `crumb-ui.<hash>.js`; the hash changes with its content. */
    public function uiFile(): string
    {
        return $this->manifest()['ui'];
    }

    public function ui(): string
    {
        return $this->read($this->uiFile());
    }

    /** `crumb-tcf.<hash>.js`, the TCF layers; the hash changes with its content. */
    public function tcfFile(): string
    {
        return $this->manifest()['tcf'];
    }

    public function tcf(): string
    {
        return $this->read($this->tcfFile());
    }

    /** `crumb-cookies.<hash>.js`, the cookie information for privacy policy pages; the hash changes with its content. */
    public function cookiesFile(): string
    {
        return $this->manifest()['cookies'];
    }

    public function cookies(): string
    {
        return $this->read($this->cookiesFile());
    }

    /** `crumb-button.<hash>.js`, the settings button; the hash changes with its content. */
    public function buttonFile(): string
    {
        return $this->manifest()['button'];
    }

    public function button(): string
    {
        return $this->read($this->buttonFile());
    }

    /** The TCF core, `__tcfapi` itself, which a TCF project's file runs before the loader. The name predates it: there is no stub. */
    public function tcfStub(): string
    {
        return $this->read($this->manifest()['tcfStub']);
    }

    /** The variant pick a project running a banner experiment runs before the loader (decision 0024). */
    public function experiment(): string
    {
        return $this->read($this->manifest()['experiment']);
    }

    /** Microsoft UET Consent Mode, which a project with UET services runs after the loader. */
    public function uet(): string
    {
        return $this->read($this->manifest()['uet']);
    }

    /** Whether `$file` is one of the files the build published. */
    public function serves(string $file): bool
    {
        return in_array($file, array_values($this->manifest()), true);
    }

    public function read(string $file): string
    {
        $path = $this->path($file);
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new RuntimeException("The runtime build has no {$file}. Run `bun run build`.");
        }

        return $contents;
    }

    /**
     * @return Manifest
     */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        /** @var Manifest $manifest */
        $manifest = json_decode($this->read('manifest.json'), true, 512, JSON_THROW_ON_ERROR);

        return $this->manifest = $manifest;
    }

    private function path(string $file): string
    {
        return rtrim((string) config('crumb.runtime_path'), '/').'/'.basename($file);
    }
}
