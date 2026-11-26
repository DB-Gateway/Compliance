<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => User::USERNAME_RULES,
        ]);

        if (! $this->canDeliverMail(config('mail.default'))) {
            return back()->withInput($request->only('username'))->withErrors([
                'username' => 'Email password recovery is unavailable. Contact your administrator.',
            ]);
        }

        $username = $validated['username'];
        $user = User::where('username', $username)->where('account_status', User::STATUS_ACTIVE)->first();
        $email = $user?->recoveryEmail();
        if ($email === null) {
            return back()->withInput($request->only('username'))->withErrors([
                'username' => 'Contact your administrator to reset your password.',
            ]);
        }

        try {
            $status = Password::sendResetLink([
                'username' => $username,
                'email' => $email,
                'account_status' => User::STATUS_ACTIVE,
            ]);
        } catch (TransportExceptionInterface) {
            return back()->withInput($request->only('username'))->withErrors([
                'username' => 'The reset link could not be sent. Try again later or contact your administrator.',
            ]);
        }

        return $status == Password::RESET_LINK_SENT
                    ? back()->with('status', __($status))
                    : back()->withInput($request->only('username'))
                        ->withErrors(['username' => __($status)]);
    }

    private function canDeliverMail(?string $mailer, array $visited = []): bool
    {
        if (! $mailer || in_array($mailer, $visited, true)) {
            return false;
        }

        $configuration = config('mail.mailers')[$mailer] ?? [];
        $transport = $configuration['transport'] ?? null;
        if (in_array($transport, [null, 'log', 'array'], true)) {
            return false;
        }

        if (! in_array($transport, ['failover', 'roundrobin'], true)) {
            return true;
        }

        $children = $configuration['mailers'] ?? [];
        foreach ($children as $child) {
            if (! $this->canDeliverMail($child, [...$visited, $mailer])) {
                return false;
            }
        }

        return $children !== [];
    }
}
