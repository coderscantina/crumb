<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FindingType;
use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cookie, storage key or third-party host one scan found, across all of its
 * pages and passes. Which service it belongs to is decided when it is read
 * (FindingMatcher); `ocd` and `ai` hold what the Open Cookie Database and a
 * model said about it.
 *
 * @property string $id
 * @property string $team_id
 * @property string $scan_id
 * @property FindingType $type
 * @property string $name cookie name, storage key or host
 * @property string|null $scope cookie domain, or `local` / `session`
 * @property bool $before_consent seen in the no-consent pass
 * @property bool $after_consent seen in the accept-all pass
 * @property array<int, string> $pages
 * @property array{path?: string, lifetime?: int|null, httpOnly?: bool, secure?: bool, sameSite?: string, initiators?: array<int, string>} $details
 * @property array{category: string, platform: string, vendor: string, description: string, retention: string, privacyPolicyUrl: string}|null $ocd
 * @property array{category: string, vendor: string, description: string}|null $ai
 */
#[Fillable(['scan_id', 'type', 'name', 'scope', 'before_consent', 'after_consent', 'pages', 'details', 'ocd', 'ai'])]
class ScanFinding extends Model
{
    use BelongsToTeam;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FindingType::class,
            'before_consent' => 'boolean',
            'after_consent' => 'boolean',
            'pages' => 'array',
            'details' => 'array',
            'ocd' => 'array',
            'ai' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Scan, $this>
     */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }
}
