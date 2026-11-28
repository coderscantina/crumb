<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use App\Support\Hosted;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fail-closed gate for every authenticated route group.
 *
 * Per-endpoint authorize() calls stay the primary layer. This exists so a
 * single forgotten check is a 403, not a data leak: unless the user holds the
 * baseline `app.access` ability, the request never reaches a controller or a
 * reactive query. On hosted crumb the team must also have accepted the
 * current DPA.
 */
class EnsureAppAccess
{
    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user === null, 401);
        abort_unless($this->authorization->can($user, 'app.access'), 403);

        // Hosted crumb processes a team's data only under an accepted DPA
        // (decision 0013). GET/POST /auth/dpa stay reachable to accept it.
        if (Hosted::dpaRequired(app(CurrentTeam::class)->id())) {
            return response()->json(['message' => __('hosted.dpa.required'), 'error_code' => 'DPA_REQUIRED'], 403);
        }

        return $next($request);
    }
}
