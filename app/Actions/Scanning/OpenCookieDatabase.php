<?php

declare(strict_types=1);

namespace App\Actions\Scanning;

/**
 * The pinned Open Cookie Database (Apache-2.0, attribution in NOTICE), read
 * from `scanner.open_cookie_database`. An exact name wins over a prefix
 * entry, and the longest prefix over a shorter one. Regenerate the file with
 * packages/scanner/scripts/open-cookie-database.ts.
 *
 * @phpstan-type Entry array{category: string, platform: string, vendor: string, description: string, retention: string, privacyPolicyUrl: string}
 */
final class OpenCookieDatabase
{
    /** @var array{exact: array<string, Entry>, prefix: array<string, Entry>}|null */
    private static ?array $index = null;

    /**
     * @return Entry|null
     */
    public function lookup(string $name): ?array
    {
        $index = self::$index ??= self::load();

        if (isset($index['exact'][$name])) {
            return $index['exact'][$name];
        }

        foreach ($index['prefix'] as $prefix => $entry) {
            if (str_starts_with($name, (string) $prefix)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @return array{exact: array<string, Entry>, prefix: array<string, Entry>}
     */
    private static function load(): array
    {
        /** @var array{rows: array<int, array{0: string, 1: int, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string}>} $data */
        $data = json_decode((string) file_get_contents((string) config('scanner.open_cookie_database')), true, flags: JSON_THROW_ON_ERROR);
        $exact = [];
        $prefix = [];

        foreach ($data['rows'] as [$name, $isPrefix, $category, $platform, $vendor, $description, $retention, $privacy]) {
            $entry = [
                'category' => $category,
                'platform' => $platform,
                'vendor' => $vendor,
                'description' => $description,
                'retention' => $retention,
                'privacyPolicyUrl' => $privacy,
            ];

            if ($isPrefix === 1) {
                $prefix[$name] ??= $entry;
            } else {
                $exact[$name] ??= $entry;
            }
        }

        uksort($prefix, fn (string|int $a, string|int $b): int => strlen((string) $b) <=> strlen((string) $a));

        return ['exact' => $exact, 'prefix' => $prefix];
    }
}
