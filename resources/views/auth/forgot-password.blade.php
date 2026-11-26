<x-guest-layout>
    <section class="gateway-auth-card" aria-labelledby="recovery-heading">
        <div class="gateway-brand">
            <div class="gateway-logo-wrap">
                <img src="{{ asset('images/gateway-logo.png') }}" alt="Gateway Logo">
            </div>
            <h1 id="recovery-heading">Forgot Password</h1>
        </div>

        <p class="gateway-sign-in-text">
            Enter your username to request a password reset link at your saved recovery address.
        </p>

        @if (session('status'))
            <p class="gateway-status" role="status">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf

            <div class="gateway-field">
                <label class="gateway-label" for="username">Username</label>
                <input class="gateway-input" id="username" name="username" type="text"
                    value="{{ is_string(old('username')) ? old('username') : '' }}"
                    required autofocus autocomplete="username"
                    @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>

                @error('username')
                    <p class="gateway-error" id="username-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button class="gateway-submit" type="submit">Send Password Reset Link</button>
        </form>

        <p class="gateway-footer"><a class="gateway-link" href="{{ route('login') }}">Back to sign in</a></p>
    </section>
</x-guest-layout>
