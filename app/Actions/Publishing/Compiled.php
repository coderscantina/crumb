<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use stdClass;

/**
 * A project compiled into the published formats, before the version stamps.
 * Objects rather than arrays, so an empty map encodes as `{}` the way the
 * schema wants it.
 */
final readonly class Compiled
{
    /**
     * @param  stdClass  $config  `$defs/Config` with version, scopeVersion and locales.base unset
     * @param  stdClass  $locales  locale => `$defs/LocaleFile`
     * @param  array{categories: array<int, string>, services: array<string, string>}  $scope
     * @param  array<int, string>  $problems  translation keys of what blocks a publish
     */
    public function __construct(
        public stdClass $config,
        public stdClass $locales,
        public array $scope,
        public array $problems,
    ) {}

    /**
     * Whether visitors who answered `$before` must be asked again: a category
     * was added, or a service was added or moved to another category. A
     * removal changes nothing for them (consent model, terms).
     *
     * @param  array{categories?: array<int, string>, services?: array<string, string>}|null  $before
     */
    public function scopeChangedFrom(?array $before): bool
    {
        if ($before === null) {
            return true;
        }

        if (array_diff($this->scope['categories'], $before['categories'] ?? []) !== []) {
            return true;
        }

        foreach ($this->scope['services'] as $service => $category) {
            if (($before['services'][$service] ?? null) !== $category) {
                return true;
            }
        }

        return false;
    }

    /**
     * The config as it is published for one version.
     */
    public static function stamp(stdClass $config, int $version, int $scopeVersion, string $localesBase): stdClass
    {
        $stamped = self::copy($config);
        $stamped->version = $version;
        $stamped->scopeVersion = $scopeVersion;
        $stamped->locales->base = $localesBase;

        return $stamped;
    }

    public static function json(stdClass $document): string
    {
        return json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Arrays and nested maps to objects, recursively, keeping lists lists. */
    public static function object(mixed $value): stdClass
    {
        $object = json_decode(json_encode($value, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);

        return $object instanceof stdClass ? $object : new stdClass;
    }

    private static function copy(stdClass $object): stdClass
    {
        return self::object($object);
    }
}
