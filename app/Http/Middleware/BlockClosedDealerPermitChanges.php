<?php

namespace App\Http\Middleware;

use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockClosedDealerPermitChanges
{
    public function handle(Request $request, Closure $next): Response
    {
        $site = $request->route('site');

        if (! $request->isMethodSafe() && $site instanceof Site && $site->isDealerClosed()) {
            abort(403, 'This dealer is closed. Reopen it before changing its permits.');
        }

        return $next($request);
    }
}
