<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountAdministration;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'pageTitle' => 'My Profile',
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (is_string($request->input('username'))) {
            $request->merge(['username' => strtolower(trim($request->input('username')))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [...User::USERNAME_RULES, 'unique:users,username,'.$user->id],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $photo = $request->file('profile_photo');
        $newPath = $photo?->store('profile-photos', 'public');
        if ($newPath === false) {
            throw ValidationException::withMessages(['profile_photo' => 'The profile photo could not be saved. Please try again.']);
        }

        try {
            $previousPath = DB::transaction(function () use ($request, $user, $validated, $newPath) {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
                $previousPath = $lockedUser->profile_photo_path;
                $oldValues = [
                    'name' => $lockedUser->name,
                    'username' => $lockedUser->username,
                    'profile_photo_changed' => false,
                ];
                $lockedUser->name = $validated['name'];
                $lockedUser->username = $validated['username'];
                if ($newPath !== null) {
                    $lockedUser->profile_photo_path = $newPath;
                }
                $lockedUser->save();

                $newValues = [
                    'name' => $lockedUser->name,
                    'username' => $lockedUser->username,
                    'profile_photo_changed' => $newPath !== null,
                ];

                if ($oldValues !== $newValues) {
                    app(AuditLogger::class)->record(
                        action: 'profile_updated',
                        module: AuditLog::MODULE_AUTHENTICATION,
                        description: "{$lockedUser->name} ({$lockedUser->username}) updated their profile details.",
                        subject: $lockedUser,
                        oldValues: $oldValues,
                        newValues: $newValues,
                        request: $request,
                        actor: $lockedUser,
                    );
                }

                return $previousPath;
            });
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }

            throw $exception;
        }

        if ($newPath !== null && $previousPath && $previousPath !== $newPath) {
            Storage::disk('public')->delete($previousPath);
        }

        return Redirect::route('profile.edit')
            ->with('status', 'profile-updated');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = DB::transaction(function () use ($request) {
            $accounts = app(AccountAdministration::class);
            $user = $accounts->lockForChange($request->user(), null, null, 'password', 'userDeletion');
            $accounts->audit($request, $user, 'user_deleted', $accounts->snapshot($user), null);
            Password::deleteToken($user);
            $user->assignedBranches()->detach();
            $user->delete();

            return $user;
        });

        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
