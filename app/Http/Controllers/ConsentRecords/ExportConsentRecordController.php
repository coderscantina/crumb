<?php

declare(strict_types=1);

namespace App\Http\Controllers\ConsentRecords;

use App\Actions\Consent\ExportConsentRecords;
use App\Enums\ConsentOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConsentRecords\ExportConsentRecordRequest;
use App\Models\Client;
use App\Models\ConsentRecord;
use App\Models\Project;
use App\Support\Export\ExportFormat;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/consent-records/export: a project's or a client's consent records
 * as a download. Another team's project or client is a 404 through the team
 * scope; a client's person gets their own client's records only.
 */
final class ExportConsentRecordController extends Controller
{
    public function __invoke(ExportConsentRecordRequest $request, ExportConsentRecords $export): StreamedResponse
    {
        $scope = $request->filled('projectId')
            ? Project::query()->with('client')->findOrFail($request->string('projectId')->toString())
            : Client::query()->findOrFail($request->string('clientId')->toString());

        $this->authorize($scope instanceof Project ? 'viewProject' : 'viewClient', [ConsentRecord::class, $scope]);

        return $export->execute(
            $scope,
            ExportFormat::from($request->string('format')->toString()),
            $request->date('from', 'Y-m-d'),
            $request->date('to', 'Y-m-d'),
            $request->enum('outcome', ConsentOutcome::class),
            $request->filled('region') ? $request->string('region')->toString() : null,
        );
    }
}
