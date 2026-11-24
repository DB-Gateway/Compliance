<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0B0F1A">
    <title>{{ config('app.name', 'Compliance Management System') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/login-des.css') }}?v={{ filemtime(public_path('css/login-des.css')) }}">
    @include('auth.demo-account-picker')
    @yield('demoAccountStyles')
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
        <section class="login-card" aria-labelledby="loginHeading">
            <header class="login-header">
                <a class="brand-orb" href="{{ url('/') }}" aria-label="Gateway home">
                    <img src="{{ asset('images/gateway-login-logo.png') }}" alt="Gateway Logo">
                </a>
                <p class="brand-kicker" id="loginHeading">Compliance Management System</p>
                <p class="login-intro">Sign in to your account</p>
            </header>

            @if (session('status'))
                <div class="alert alert-status" role="status">
                    <x-icons.check />
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-error" id="loginErrors" role="alert">
                    <x-icons.triangle-alert />
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="login-form">
                @csrf

                <div class="form-group">
                    <label class="sr-only" for="username">Username</label>
                    <div class="input-shell @error('username') has-error @enderror">
                        <x-icons.user-round class="field-icon" />
                        <input
                            id="username"
                            type="text"
                            name="username"
                            value="{{ old('username') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="Enter username"
                            @error('username') aria-invalid="true" aria-describedby="usernameError" @enderror
                        >
                    </div>
                    @error('username')
                        <p class="field-error" id="usernameError">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label class="sr-only" for="password">Password</label>
                    <div class="input-shell @error('password') has-error @enderror">
                        <x-icons.lock-keyhole class="field-icon" />
                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••"
                            @error('password') aria-invalid="true" aria-describedby="passwordError" @enderror
                        >
                        <button
                            class="password-toggle"
                            id="passwordToggle"
                            type="button"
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

                <div class="form-options">
                    <label class="remember-option" for="remember">
                        <input id="remember" type="checkbox" name="remember" @checked(old('remember'))>
                        <span>Remember me</span>
                    </label>

                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}">Forgot your password?</a>
                    @endif
                </div>

                <button type="submit" class="login-button">Log in</button>
            </form>

            @if (config('compliance.registration.enabled') && Route::has('register'))
                <p class="auth-switch">
                    Need a compliance account?
                    <a href="{{ route('register') }}">Sign up</a>
                </p>
            @endif

            <p class="copyright">&copy; {{ date('Y') }} Gateway Motors. All Rights Reserved.</p>
        </section>
        @yield('demoAccountPanel')
    </main>

    <script>
        (() => {
            const password = document.getElementById('password');
            const toggle = document.getElementById('passwordToggle');

            if (!password || !toggle) return;

            toggle.addEventListener('click', () => {
                const reveal = password.type === 'password';
                password.type = reveal ? 'text' : 'password';
                toggle.classList.toggle('is-visible', reveal);
                toggle.setAttribute('aria-pressed', String(reveal));
                toggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                password.focus({ preventScroll: true });
            });
        })();
    </script>
</body>
</html>
