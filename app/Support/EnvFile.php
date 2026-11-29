<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Writes a `.env` from values a person typed into the web installer. Every
 * value is double-quoted with `\`, `"` and `$` escaped, so a password can
 * neither end its line early nor pull in another variable, and a value with
 * a line break or a control character is refused instead of written.
 */
final class EnvFile
{
    /**
     * @param  array<string, string>  $values
     */
    public static function render(array $values): string
    {
        $lines = [];

        foreach ($values as $key => $value) {
            if (preg_match('/\A[A-Z][A-Z0-9_]*\z/', $key) !== 1) {
                throw new InvalidArgumentException("Not an environment variable name: {$key}");
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new InvalidArgumentException("{$key} holds a line break or a control character.");
            }

            $lines[] = $key.'="'.addcslashes($value, '\\"$').'"';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Writes through a temporary file and a rename, so a reader never sees half
     * a file, and refuses to replace an existing one.
     *
     * @param  array<string, string>  $values
     */
    public static function create(string $path, array $values): void
    {
        if (file_exists($path)) {
            throw new RuntimeException("{$path} exists already.");
        }

        $tmp = $path.'.tmp.'.bin2hex(random_bytes(4));

        if (file_put_contents($tmp, self::render($values)) === false) {
            throw new RuntimeException("Unable to write {$tmp}");
        }

        // The file holds the app key and the database password: no one but
        // the account PHP runs as, and its group, reads it.
        chmod($tmp, 0640);

        if (! rename($tmp, $path)) {
            @unlink($tmp);

            throw new RuntimeException("Unable to write {$path}");
        }
    }
}
