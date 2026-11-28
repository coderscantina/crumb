<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The network an address belongs to, which is all a consent record keeps of
 * it: IPv4 truncated to /24, IPv6 to /48. An IPv4-mapped IPv6 address counts
 * as IPv4. A 6to4 address (2002::/16) carries the whole IPv4 address in its
 * first 48 bits, so it keeps 40: the prefix and the IPv4 /24.
 */
final class IpNetwork
{
    public static function of(?string $ip): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = (string) inet_pton($ip);

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $kept = match (true) {
            strlen($packed) === 4 => 3,
            str_starts_with($packed, "\x20\x02") => 5,
            default => 6,
        };

        return (string) inet_ntop(substr($packed, 0, $kept).str_repeat("\0", strlen($packed) - $kept));
    }
}
