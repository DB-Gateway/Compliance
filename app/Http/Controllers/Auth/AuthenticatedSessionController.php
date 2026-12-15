<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\BrowserPushController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Models\BrowserPushSubscription;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return response()->view('auth.login')->header('Cache-Control', 'no-store, private');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();

        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));

        app(AuditLogger::class)->record(
            action: 'user_logged_in',
            module: AuditLog::MODULE_AUTHENTICATION,
            description: "{$user->name} ({$user->username}) signed in to the system.",
            subject: $user,
            newValues: [
                'username' => $user->username,
                'system_role' => $user->system_role,
                'must_change_password' => (bool) $user->must_change_password,
            ],
            request: $request,
            actor: $user,
        );

        if ($user->must_change_password) {
            return redirect()
                ->route('password.change.show')
                ->with('warning', 'Please change your temporary password before continuing.');
        }

        $defaultRoute = $user->isSystemAdministrator()
            ? route('admin.dashboard', absolute: false)
            : route('dashboard', absolute: false);

        return redirect()->intended($defaultRoute);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $device = $request->session()->get(BrowserPushController::SESSION_DEVICE);
        if ($user && $device) {
            rescue(fn () => BrowserPushSubscription::where('user_id', $user->id)->where('endpoint_hash', $device)->delete());
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user) {
            rescue(fn () => app(AuditLogger::class)->record(
                action: 'user_logged_out',
                module: AuditLog::MODULE_AUTHENTICATION,
                description: "{$user->name} ({$user->username}) signed out of the system.",
                subject: $user,
                newValues: [
                    'username' => $user->username,
                    'system_role' => $user->system_role,
                ],
                request: $request,
                actor: $user,
            ));
        }

        return redirect()->route('login');
    }
}
