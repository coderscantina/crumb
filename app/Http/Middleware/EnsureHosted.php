<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Hosted;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Routes that exist on hosted crumb only (CRUMB_HOSTED); elsewhere a 404. */
final class EnsureHosted
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Hosted::enabled(), 404);

        return $next($request);
    }
}
