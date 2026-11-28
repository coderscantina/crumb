<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * The banner runtime as `bun run build` in packages/runtime wrote it: the
 * loader every project file ends with, and the UI chunk published beside
 * the project files (packages/runtime/README.md, publishing).
 */
final class RuntimeBuild
{
    /** @var array{loader: string, ui: string}|null */
    private ?array $manifest = null;

    public function loader(): string
    {
        return $this->read($this->manifest()['loader']);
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

    /** Whether `$file` is one of the two files the build published. */
    public function serves(string $file): bool
    {
        return in_array($file, [$this->manifest()['loader'], $this->manifest()['ui']], true);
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
     * @return array{loader: string, ui: string}
     */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        /** @var array{loader: string, ui: string} $manifest */
        $manifest = json_decode($this->read('manifest.json'), true, 512, JSON_THROW_ON_ERROR);

        return $this->manifest = $manifest;
    }

    private function path(string $file): string
    {
        return rtrim((string) config('crumb.runtime_path'), '/').'/'.basename($file);
    }
}
