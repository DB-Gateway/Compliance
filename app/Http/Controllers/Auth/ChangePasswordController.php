<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\UserSessionRevoker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ChangePasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.change-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (Hash::check($validated['password'], $request->user()->password)) {
            return back()->withErrors(['password' => 'Your new password must be different from your current password.']);
        }

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
            'must_change_password' => false,
            'imported_default_password' => false,
            'password_changed_at' => now(),
        ])->save();

        app(UserSessionRevoker::class)->revoke($request->user(), $request->session()->getId());
        $request->session()->regenerate(true);

        app(AuditLogger::class)->record(
            action: 'password_changed',
            module: AuditLog::MODULE_AUTHENTICATION,
            description: "{$request->user()->name} ({$request->user()->username}) completed first-login password update.",
            subject: $request->user(),
            newValues: [
                'reason' => 'first_login',
                'must_change_password' => false,
            ],
            request: $request,
        );

        $targetRoute = $request->user()->isSystemAdministrator() ? 'admin.dashboard' : 'dashboard';

        return redirect()
            ->route($targetRoute)
            ->with('success', 'Password updated successfully. Welcome to the Compliance Management System.');
    }
}
