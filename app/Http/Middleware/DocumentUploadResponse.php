<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DocumentUploadResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response instanceof RedirectResponse && $request->expectsJson()
            && $request->header('X-Gateway-Upload') === 'progress') {
            // Let the browser follow the redirect once, so the destination receives the flash message.
            return response()->json(['redirect_url' => $response->getTargetUrl()]);
        }

        return $response;
    }
}
