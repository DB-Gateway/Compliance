<x-app-layout>
    <style>
        .profile-page {
            max-width: 980px;
            margin: 0 auto;
            display: grid;
            gap: 16px;
            font-family: var(--ui-font-sans, 'Inter', sans-serif);
        }

        .profile-photo-row {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 22px;
        }

        .profile-photo-preview {
            width: 92px;
            height: 92px;
            display: grid;
            flex: 0 0 92px;
            place-items: center;
            overflow: hidden;
            border: 3px solid #edf2f8;
            border-radius: 50%;
            color: #fff;
            background: #143352;
            font-size: 30px;
            font-weight: 800;
        }

        .profile-photo-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .profile-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }

        @media (max-width: 640px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }

            .profile-photo-row {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>

    <section class="profile-page">
        <x-ui.page-header class="mb-0"
            eyebrow="ACCOUNT SETTINGS"
            title="My Profile"
            subtitle="Update your account information and profile photo."
        />

        @if (session('status') === 'profile-updated')
            <x-ui.alert variant="success">
                Your profile has been updated successfully.
            </x-ui.alert>
        @endif

        <x-ui.panel
            title="Profile Information"
            subtitle="Your profile photo appears in the top-right account header."
        >
            <x-slot:icon><x-icons.user-round width="17" height="17" /></x-slot:icon>

            <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
                @csrf
                @method('PATCH')

                <div class="profile-photo-row">
                    <div class="profile-photo-preview">
                        @if ($user->profilePhotoUrl())
                            <span id="profilePhotoInitial" style="display: none;">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </span>
                            <img id="profilePhotoPreview" src="{{ $user->profilePhotoUrl() }}" alt="{{ $user->name }}"
                                onerror="this.style.display='none'; document.getElementById('profilePhotoInitial').style.display='inline';">
                        @else
                            <span id="profilePhotoInitial">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </span>
                            <img id="profilePhotoPreview" src="" alt="" style="display: none;">
                        @endif
                    </div>

                    <div style="width: min(420px, 100%);">
                        <x-ui.field
                            label="Profile Photo"
                            for="profile_photo"
                            name="profile_photo"
                            hint="JPG, PNG, or WEBP only. Maximum file size: 5 MB."
                        >
                            <x-ui.file-input
                                id="profile_photo"
                                name="profile_photo"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            />
                        </x-ui.field>
                    </div>
                </div>

                <div class="profile-grid">
                    <x-ui.field label="Full Name" for="name" name="name" :required="true">
                        <x-ui.input id="name" name="name" type="text" :value="old('name', $user->name)" required autofocus />
                    </x-ui.field>

                    <x-ui.field label="Username" for="username" name="username" :required="true">
                        <x-ui.input id="username" name="username" type="text" :value="old('username', $user->username)" required />
                    </x-ui.field>

                    <x-ui.field label="System Role">
                        <x-ui.readonly>{{ $user->role_display_name }}</x-ui.readonly>
                    </x-ui.field>

                    <x-ui.field label="Department">
                        <x-ui.readonly>{{ $user->department ?: 'Not Set' }}</x-ui.readonly>
                    </x-ui.field>
                </div>

                <div class="profile-actions">
                    <x-ui.button type="submit" variant="primary">
                        Save Profile Changes
                    </x-ui.button>
                </div>
            </form>
        </x-ui.panel>

        <x-ui.panel
            title="Change Password"
            subtitle="Use a strong password that is not shared with another account."
        >
            <x-slot:icon><x-icons.lock-keyhole width="17" height="17" /></x-slot:icon>

            @include('profile.partials.update-password-form')
        </x-ui.panel>

        <x-ui.panel
            title="Delete Account"
            subtitle="This action permanently removes your account and cannot be undone."
        >
            <x-slot:icon><x-icons.triangle-alert width="17" height="17" /></x-slot:icon>

            @include('profile.partials.delete-user-form')
        </x-ui.panel>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const input = document.getElementById('profile_photo');
            const preview = document.getElementById('profilePhotoPreview');
            const initial = document.getElementById('profilePhotoInitial');
            let previewObjectUrl = null;

            if (!input || !preview) {
                return;
            }

            input.addEventListener('change', function () {
                const file = this.files && this.files[0];

                if (!file) {
                    return;
                }

                if (previewObjectUrl) {
                    URL.revokeObjectURL(previewObjectUrl);
                }

                previewObjectUrl = URL.createObjectURL(file);
                preview.src = previewObjectUrl;
                preview.style.display = 'block';

                if (initial) {
                    initial.style.display = 'none';
                }
            });

            window.addEventListener('beforeunload', function () {
                if (previewObjectUrl) {
                    URL.revokeObjectURL(previewObjectUrl);
                    previewObjectUrl = null;
                }
            });
        });
    </script>
</x-app-layout>
