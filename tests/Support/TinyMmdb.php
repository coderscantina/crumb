<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Writes a MaxMind DB file with a handful of networks, shaped like DB-IP
 * Lite's city database, so the region lookup runs through the real reader
 * without the 130 MB download. Enough of the format for that and no more:
 * an IPv6 tree with 24-bit records, networks that do not overlap, and
 * strings, unsigned integers, booleans, maps and lists as values.
 * https://maxmind.github.io/MaxMind-DB/
 */
final class TinyMmdb
{
    /**
     * @param  array<string, array<string, mixed>>  $networks  CIDR => record
     */
    public static function write(string $path, array $networks): void
    {
        /** @var list<array{0: int|null, 1: int|null}> $nodes branch => node index, or -1 - data offset */
        $nodes = [[null, null]];
        $data = '';

        foreach ($networks as $cidr => $record) {
            [$address, $prefix] = explode('/', $cidr);
            $packed = (string) inet_pton($address);
            $bits = strlen($packed) === 4 ? str_repeat('0', 96) : '';
            $prefix = (int) $prefix + strlen($bits);
            foreach (str_split($packed) as $byte) {
                $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
            }

            $node = 0;
            for ($depth = 0; $depth < $prefix - 1; $depth++) {
                $branch = (int) $bits[$depth];
                if ($nodes[$node][$branch] === null) {
                    $nodes[] = [null, null];
                    $nodes[$node][$branch] = count($nodes) - 1;
                }
                $node = (int) $nodes[$node][$branch];
            }
            $nodes[$node][(int) $bits[$prefix - 1]] = -1 - strlen($data);
            $data .= self::encode($record);
        }

        $count = count($nodes);
        $tree = '';
        foreach ($nodes as $branches) {
            foreach ($branches as $value) {
                $record = match (true) {
                    $value === null => $count,
                    $value < 0 => $count + 16 + (-1 - $value),
                    default => $value,
                };
                $tree .= substr(pack('N', $record), 1);
            }
        }

        file_put_contents($path, $tree.str_repeat("\0", 16).$data."\xAB\xCD\xEFMaxMind.com".self::encode([
            'binary_format_major_version' => self::uint(2, 5),
            'binary_format_minor_version' => self::uint(0, 5),
            'build_epoch' => self::uint(time(), 9),
            'database_type' => 'DBIP-City-Lite',
            'description' => ['en' => 'crumb test database'],
            'ip_version' => self::uint(6, 5),
            'languages' => ['en'],
            'node_count' => self::uint($count, 6),
            'record_size' => self::uint(24, 5),
        ]));
    }

    /** An unsigned integer of a given MaxMind type: 5 uint16, 6 uint32, 9 uint64. */
    private static function uint(int $value, int $type): object
    {
        return (object) ['type' => $type, 'value' => $value];
    }

    private static function encode(mixed $value): string
    {
        return match (true) {
            is_string($value) => self::control(2, strlen($value)).$value,
            is_bool($value) => self::control(14, (int) $value),
            is_int($value) => self::encode(self::uint($value, 6)),
            is_object($value) => self::unsigned($value),
            is_array($value) && array_is_list($value) => self::control(11, count($value)).implode('', array_map(self::encode(...), $value)),
            is_array($value) => self::control(7, count($value)).implode('', array_map(
                fn (string|int $key, mixed $item): string => self::encode((string) $key).self::encode($item),
                array_keys($value),
                $value,
            )),
            default => throw new \InvalidArgumentException('Unsupported value'),
        };
    }

    private static function unsigned(object $uint): string
    {
        /** @var object{type: int, value: int} $uint */
        $bytes = ltrim(pack('J', $uint->value), "\0");

        return self::control($uint->type, strlen($bytes)).$bytes;
    }

    private static function control(int $type, int $size): string
    {
        $extended = $type > 7;
        $head = ($extended ? 0 : $type) << 5;

        [$sizeBits, $sizeBytes] = match (true) {
            $size < 29 => [$size, ''],
            $size < 285 => [29, chr($size - 29)],
            default => [30, pack('n', $size - 285)],
        };

        return chr($head | $sizeBits).($extended ? chr($type - 7) : '').$sizeBytes;
    }
}
