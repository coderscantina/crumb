<?php

declare(strict_types=1);

namespace App\Http\Controllers\Install;

use App\Data\UpgradeData;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\InstallState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * POST /api/upgrade: an owner confirms the update after new code was
 * uploaded over a zip install (decision 0014), and kit:setup runs the
 * pending migrations, syncs the roles and records the new version.
 */
final class UpgradeController extends Controller
{
    public function __invoke(Request $request, InstallState $state): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(UpgradeData::mayRun($user), 403);
        abort_if($state->pendingUpgradeFrom() === null, 409, __('upgrade.nothing_pending'));

        $status = Artisan::call('kit:setup');

        abort_unless($status === 0, 500, __('upgrade.failed'));

        return response()->json(['version' => $state->recordedVersion()]);
    }
}
