<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordHasBeenChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && $request->user()->must_change_password) {
            return redirect()
                ->route('password.change.show')
                ->with('warning', 'Please change your temporary password before continuing.');
        }

        return $next($request);
    }
}
