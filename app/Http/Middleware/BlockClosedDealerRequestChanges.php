<?php

namespace App\Http\Middleware;

use App\Models\DealerApplication;
use App\Models\LtoAccreditation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockClosedDealerRequestChanges
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $application = $request->route('dealerApplication');
        $accreditation = $request->route('accreditation');
        $site = match (true) {
            $application instanceof DealerApplication => $application->site,
            $accreditation instanceof LtoAccreditation => $accreditation->site,
            default => null,
        };

        abort_if($site?->isDealerClosed(), 403, 'This dealer is closed. Reopen it before changing its requests.');

        return $next($request);
    }
}
