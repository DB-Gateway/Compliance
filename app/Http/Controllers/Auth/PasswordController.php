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

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        app(UserSessionRevoker::class)->revoke($request->user(), $request->session()->getId());
        $request->session()->regenerate(true);

        app(AuditLogger::class)->record(
            action: 'password_changed',
            module: AuditLog::MODULE_AUTHENTICATION,
            description: "{$request->user()->name} ({$request->user()->username}) updated their account password.",
            subject: $request->user(),
            newValues: [
                'reason' => 'self_service',
            ],
            request: $request,
        );

        return back()->with('status', 'password-updated');
    }
}
