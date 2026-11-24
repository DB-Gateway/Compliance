<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict a route to one or more system roles.
 *
 * Usage: ->middleware('role:system_admin') or ->middleware('role:dnd,system_admin')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(in_array($request->user()?->system_role, $roles, true), 403);

        return $next($request);
    }
}
