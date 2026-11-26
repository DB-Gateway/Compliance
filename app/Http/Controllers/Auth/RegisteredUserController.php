<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        abort_unless((bool) config('compliance.registration.enabled', true), 404);

        $allowedRoles = (array) config('compliance.registration.allowed_roles', [User::ROLE_DND]);
        $roleOptions = array_intersect_key(User::ROLES, array_flip($allowedRoles));

        return response()
            ->view('auth.register', [
                'roleOptions' => $roleOptions,
                'defaultRole' => (string) config('compliance.registration.default_role', User::ROLE_DND),
                'requireApproval' => (bool) config('compliance.registration.require_approval', false),
                'areas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        abort_unless((bool) config('compliance.registration.enabled', true), 404);

        $validated = $request->validated();
        $requireApproval = (bool) config('compliance.registration.require_approval', false);
        $role = $validated['system_role'] ?? (string) config('compliance.registration.default_role', User::ROLE_DND);

        $passwordHash = Hash::make($validated['password']);
        $user = DB::transaction(function () use ($request, $validated, $role, $requireApproval, $passwordHash): User {
            $user = User::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
                'password' => $passwordHash,
                'system_role' => $role,
                'department' => $role === User::ROLE_DND ? 'Dealers Network Development' : null,
                'area_id' => $validated['area_id'] ?? null,
                'account_status' => $requireApproval ? User::STATUS_INACTIVE : User::STATUS_ACTIVE,
                'must_change_password' => false,
                'password_changed_at' => now(),
                'imported_default_password' => false,
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'action' => 'user_registered',
                'module' => 'Authentication',
                'description' => 'Self-registered account created via Sign Up shell.',
                'new_values' => [
                    'username' => $user->username,
                    'system_role' => $user->system_role,
                    'account_status' => $user->account_status,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $user;
        });

        event(new Registered($user));

        if ($requireApproval) {
            return redirect()
                ->route('login')
                ->with('status', 'Your account request has been submitted and is awaiting System Administrator approval.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));

        return redirect()
            ->route('dashboard')
            ->with('success', 'Account created successfully. Welcome to the Compliance Management System.');
    }
}
