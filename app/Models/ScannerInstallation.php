<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A worker allowed to pull scan jobs and post results, for every team of the
 * install. The token authenticates both endpoints; the secret signs results
 * and never travels with them. `php artisan scanner:install` makes one and
 * prints both once.
 *
 * @property string $id
 * @property string $name
 * @property string $token_hash
 * @property string $secret
 * @property Carbon|null $last_seen_at
 */
#[Fillable(['name', 'token_hash', 'secret', 'last_seen_at'])]
#[Hidden(['token_hash', 'secret'])]
class ScannerInstallation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'last_seen_at' => 'datetime'];
    }

    /**
     * A new installation and its plain token, which is not stored.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(string $name): array
    {
        $token = 'crumbscan_'.Str::random(40);
        $installation = self::query()->create([
            'name' => $name,
            'token_hash' => hash('sha256', $token),
            'secret' => bin2hex(random_bytes(32)),
        ]);

        return [$installation, $token];
    }

    public static function forToken(string $token): ?self
    {
        return $token === '' ? null : self::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /** Whether `$signature` is the HMAC-SHA256 of the raw body with this installation's secret, in hex. */
    public function signed(string $body, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $body, $this->secret), strtolower(trim($signature)));
    }
}
