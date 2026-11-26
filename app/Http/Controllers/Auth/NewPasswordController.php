<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserSessionRevoker;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'username' => User::USERNAME_RULES,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::where('username', $validated['username'])->where('account_status', User::STATUS_ACTIVE)->first();
        $email = $user?->recoveryEmail();
        if ($email === null) {
            return back()->withInput($request->only('username'))->withErrors(['username' => __(Password::INVALID_USER)]);
        }

        $status = Password::reset(
            $validated + ['email' => $email, 'account_status' => User::STATUS_ACTIVE],
            function (User $user, #[\SensitiveParameter] string $password) {
                if ($user->requiresLegacyPasswordReplacement() && Hash::check($password, $user->password)) {
                    throw ValidationException::withMessages(['password' => 'Choose a password different from your temporary password.']);
                }

                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                    'must_change_password' => false,
                    'imported_default_password' => false,
                    'password_changed_at' => now(),
                ])->save();

                app(UserSessionRevoker::class)->revoke($user);

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        return $status == Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status', __($status))
                    : back()->withInput($request->only('username'))
                        ->withErrors(['username' => __($status)]);
    }
}
