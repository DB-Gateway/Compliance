<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureComplianceFeature;
use App\Http\Middleware\EnsurePasswordHasBeenChanged;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [AuthenticateSession::class]);

        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'feature' => EnsureComplianceFeature::class,
            'password.changed' => EnsurePasswordHasBeenChanged::class,
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (HttpException $exception, Request $request) {
            if (! ($exception->getPrevious() instanceof TokenMismatchException) || $request->expectsJson()) {
                return null;
            }

            if ($request->routeIs('login.store')) {
                return redirect()->route('login', status: 303)->withErrors([
                    'username' => 'Your sign-in page expired. Please sign in again.',
                ]);
            }

            if ($request->routeIs('logout')) {
                // An older tab must never sign out the account that replaced it.
                $user = $request->user();
                if (! $user) {
                    return redirect()->route('login', status: 303);
                }

                $dashboard = $user->isSystemAdministrator() ? 'admin.dashboard' : 'dashboard';

                return redirect()->route($dashboard, status: 303)->with('logout_notice', true);
            }

            return null;
        });
    })->create();
