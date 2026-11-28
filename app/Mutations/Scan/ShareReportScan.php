<?php

declare(strict_types=1);

namespace App\Mutations\Scan;

use App\Actions\Scanning\ScanReportLink;
use App\Data\ScanArgs;
use App\Data\ScanReportLinkData;
use App\Enums\ScanStatus;
use App\Models\Scan;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Kit\Reactive\Attributes\ReactiveMutation;
use Kit\Reactive\Mutation;
use Spatie\LaravelData\Data;

/**
 * A link to a finished scan's report to send a client: signed, opens that
 * one report without signing in, and expires after ScanReportLink::DAYS
 * days. Writes nothing; whoever may change the project may share it.
 *
 * @extends Mutation<ScanArgs>
 */
#[ReactiveMutation('scans.shareReport', result: ScanReportLinkData::class)]
final class ShareReportScan extends Mutation
{
    public static function args(): string
    {
        return ScanArgs::class;
    }

    public function authorize(Authenticatable $user, Data $args): void
    {
        $this->gate($user)->authorize('update', Scan::query()->findOrFail($args->scanId)->project);
    }

    public function handle(Data $args): ScanReportLinkData
    {
        $scan = Scan::query()->findOrFail($args->scanId);

        if ($scan->status !== ScanStatus::Done) {
            throw ValidationException::withMessages(['scanId' => __('scans.report_unfinished')]);
        }

        ['url' => $url, 'expiresAt' => $expiresAt] = ScanReportLink::for($scan);

        return new ScanReportLinkData(url: $url, expiresAt: $expiresAt->toIso8601String());
    }
}
