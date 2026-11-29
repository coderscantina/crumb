<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The Public Suffix List (resources/data/public-suffix-list.dat, MPL-2.0,
 * see NOTICE): names under which anyone can register a domain, such as
 * `com`, `co.uk` or `github.io`. Browsers refuse cookies on them, so a
 * shared consent cookie must sit on a domain below one. To update, download
 * https://publicsuffix.org/list/public_suffix_list.dat over the file.
 */
final class PublicSuffixes
{
    /** @var array{rules: array<string, true>, exceptions: array<string, true>}|null */
    private static ?array $list = null;

    /** Whether a lowercase ASCII host name is a public suffix itself. */
    public static function contains(string $domain): bool
    {
        ['rules' => $rules, 'exceptions' => $exceptions] = self::$list ??= self::load();

        if (isset($exceptions[$domain])) {
            return false;
        }

        $labels = explode('.', $domain);

        // A single label is a top-level domain, which the list's implicit `*` rule covers.
        return count($labels) === 1
            || isset($rules[$domain])
            || isset($rules['*.'.implode('.', array_slice($labels, 1))]);
    }

    /**
     * @return array{rules: array<string, true>, exceptions: array<string, true>}
     */
    private static function load(): array
    {
        $rules = [];
        $exceptions = [];
        $lines = file(resource_path('data/public-suffix-list.dat'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $rule = trim($line);

            if ($rule === '' || str_starts_with($rule, '//')) {
                continue;
            }

            // Rules with non-ASCII labels match the punycode form host names are validated in.
            $ascii = idn_to_ascii(ltrim($rule, '!'), IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $ascii = $ascii === false ? ltrim($rule, '!') : strtolower($ascii);

            if (str_starts_with($rule, '!')) {
                $exceptions[$ascii] = true;
            } else {
                $rules[$ascii] = true;
            }
        }

        return ['rules' => $rules, 'exceptions' => $exceptions];
    }
}
