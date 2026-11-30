<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TrustHosts, except for `/up`. A load balancer's health check sends the target's
 * IP as its Host and cannot be told otherwise, so it would only ever see a 400.
 * `/up` builds no URL from the host, which is what the check protects.
 */
class TrustHostsExceptHealthCheck extends TrustHosts
{
    /**
     * @param  Closure(Request): Response  $next
     * @return Response
     */
    public function handle(Request $request, $next)
    {
        if ($request->is('up')) {
            // The list is static, and an Octane worker keeps it from the last request.
            Request::setTrustedHosts([]);

            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
