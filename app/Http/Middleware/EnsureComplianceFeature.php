<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforce compliance module feature flags defined in config/compliance.php.
 *
 * Usage: ->middleware('feature:permits_licenses')
 */
class EnsureComplianceFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless((bool) config("compliance.features.{$feature}", false), 404);

        return $next($request);
    }
}
