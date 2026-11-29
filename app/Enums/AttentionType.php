<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why a project needs someone, most urgent first. */
#[TypeScript]
enum AttentionType: string
{
    /** The last scan found something set before consent or not declared. */
    case Violations = 'violations';
    /** The last install check did not find the banner on a domain. */
    case Install = 'install';
    /** The last scan failed. */
    case ScanFailed = 'scan-failed';
    /** A publish waits for the client's approval. */
    case Approval = 'approval';
    /** Changed since the live version was published. */
    case Unpublished = 'unpublished';
    /** Never published. */
    case Draft = 'draft';
    /** Live, and never scanned. */
    case ScanMissing = 'scan-missing';
    /** Live, and the last scan is older than two weeks. */
    case ScanStale = 'scan-stale';
    /** Offers languages whose texts no person has checked. */
    case Texts = 'texts';

    /** The place in the order above. */
    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
