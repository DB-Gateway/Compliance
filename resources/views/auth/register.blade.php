<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0B0F1A">
    <title>Sign Up — {{ config('app.name', 'Compliance Management System') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/login-des.css') }}?v={{ filemtime(public_path('css/login-des.css')) }}">
</head>
<body>
    <div class="ambient-lines" aria-hidden="true">
        <span class="beam beam-red beam-red-one"></span>
        <span class="beam beam-red beam-red-two"></span>
        <span class="beam beam-red beam-red-three"></span>
        <span class="beam beam-blue beam-blue-one"></span>
        <span class="beam beam-red beam-red-four"></span>
        <span class="beam beam-red beam-red-five"></span>
    </div>

    <main class="login-shell">
        <section class="login-card register-card" aria-labelledby="registerHeading">
            <header class="login-header">
                <a class="brand-orb" href="{{ route('login') }}" aria-label="Gateway login">
                    <img src="{{ asset('images/gateway-login-logo.png') }}" alt="Gateway Logo">
                </a>
                <p class="brand-kicker" id="registerHeading">Compliance Management System</p>
                <p class="login-intro">Create your compliance account</p>
            </header>

            @if ($requireApproval)
                <div class="alert alert-status" role="status">
                    <x-icons.clock />
                    <span>New registrations require System Administrator activation before sign-in.</span>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-error" id="registerErrors" role="alert">
                    <x-icons.triangle-alert />
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('register.store') }}" class="login-form">
                @csrf

                <div class="form-group">
                    <label class="field-label" for="name">Full Name</label>
                    <div class="input-shell @error('name') has-error @enderror">
                        <x-icons.user-round class="field-icon" />
                        <input
                            id="name"
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            required
                            autofocus
                            autocomplete="name"
                            placeholder="Enter full name"
                            @error('name') aria-invalid="true" aria-describedby="nameError" @enderror
                        >
                    </div>
                    @error('name')
                        <p class="field-error" id="nameError">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="field-label" for="username">Username</label>
                    <div class="input-shell @error('username') has-error @enderror">
                        <x-icons.user-round class="field-icon" />
                        <input
                            id="username"
                            type="text"
                            name="username"
                            value="{{ old('username') }}"
                            required
                            autocomplete="username"
                            placeholder="Lowercase letters, numbers, ., _, -"
                            @error('username') aria-invalid="true" aria-describedby="usernameError" @enderror
                        >
                    </div>
                    @error('username')
                        <p class="field-error" id="usernameError">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="field-label" for="email">Recovery Email (Optional)</label>
                    <div class="input-shell @error('email') has-error @enderror">
                        <x-icons.inbox class="field-icon" />
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            autocomplete="email"
                            placeholder="name@gateway.ph"
                            @error('email') aria-invalid="true" aria-describedby="emailError" @enderror
                        >
                    </div>
                    @error('email')
                        <p class="field-error" id="emailError">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="field-label" for="system_role">Account Role</label>
                    <div class="input-shell @error('system_role') has-error @enderror">
                        <x-icons.shield class="field-icon" />
                        <select
                            id="system_role"
                            name="system_role"
                            @error('system_role') aria-invalid="true" aria-describedby="roleError" @enderror
                        >
                            @foreach ($roleOptions as $roleValue => $roleLabel)
                                <option value="{{ $roleValue }}" @selected(old('system_role', $defaultRole) === $roleValue)>
                                    {{ $roleLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <p class="field-hint">System Administrator accounts are provisioned internally by IT.</p>
                    @error('system_role')
                        <p class="field-error" id="roleError">{{ $message }}</p>
                    @enderror
                </div>

                @if ($areas->isNotEmpty())
                    <div class="form-group">
                        <label class="field-label" for="area_id">Assigned Area (Optional)</label>
                        <div class="input-shell @error('area_id') has-error @enderror">
                            <x-icons.map-pin class="field-icon" />
                            <select
                                id="area_id"
                                name="area_id"
                                @error('area_id') aria-invalid="true" aria-describedby="areaError" @enderror
                            >
                                <option value="">All Areas / Network-wide</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}" @selected((string) old('area_id') === (string) $area->id)>
                                        {{ $area->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        @error('area_id')
                            <p class="field-error" id="areaError">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div class="form-group">
                    <label class="field-label" for="password">Password</label>
                    <div class="input-shell @error('password') has-error @enderror">
                        <x-icons.lock-keyhole class="field-icon" />
                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autocomplete="new-password"
                            placeholder="Minimum 8 characters"
                            @error('password') aria-invalid="true" aria-describedby="passwordError" @enderror
                        >
                        <button
                            class="password-toggle"
                            type="button"
                            data-toggle-target="password"
                            aria-label="Show password"
                            aria-controls="password"
                            aria-pressed="false"
                        >
                            <x-icons.eye class="eye-open" />
                            <x-icons.eye-off class="eye-closed" />
                        </button>
                    </div>
                    @error('password')
                        <p class="field-error" id="passwordError">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="field-label" for="password_confirmation">Confirm Password</label>
                    <div class="input-shell">
                        <x-icons.lock-keyhole class="field-icon" />
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            required
                            autocomplete="new-password"
                            placeholder="Re-enter password"
                        >
                        <button
                            class="password-toggle"
                            type="button"
                            data-toggle-target="password_confirmation"
                            aria-label="Show password confirmation"
                            aria-controls="password_confirmation"
                            aria-pressed="false"
                        >
                            <x-icons.eye class="eye-open" />
                            <x-icons.eye-off class="eye-closed" />
                        </button>
                    </div>
                </div>

                <button type="submit" class="login-button">Create account</button>
            </form>

            <p class="auth-switch">
                Already have an account?
                <a href="{{ route('login') }}">Log in</a>
            </p>

            <p class="copyright">&copy; {{ date('Y') }} Gateway Motors. All Rights Reserved.</p>
        </section>
    </main>

    <script>
        (() => {
            document.querySelectorAll('.password-toggle[data-toggle-target]').forEach((toggle) => {
                const input = document.getElementById(toggle.dataset.toggleTarget);
                if (!input) return;

                toggle.addEventListener('click', () => {
                    const reveal = input.type === 'password';
                    input.type = reveal ? 'text' : 'password';
                    toggle.classList.toggle('is-visible', reveal);
                    toggle.setAttribute('aria-pressed', String(reveal));
                    toggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                    input.focus({ preventScroll: true });
                });
            });
        })();
    </script>
</body>
</html>
