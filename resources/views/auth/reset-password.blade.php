<x-guest-layout>
    <section class="gateway-auth-card" aria-labelledby="reset-heading">
        <div class="gateway-brand">
            <div class="gateway-logo-wrap">
                <img src="{{ asset('images/gateway-logo.png') }}" alt="Gateway Logo">
            </div>
            <h1 id="reset-heading">Reset Password</h1>
        </div>

        <form method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            @error('token')
                <p class="gateway-error" role="alert">{{ $message }}</p>
            @enderror

            <div class="gateway-field">
                <label class="gateway-label" for="username">Username</label>
                @php($username = old('username', $request->query('username')))
                <input class="gateway-input" id="username" name="username" type="text"
                    value="{{ is_string($username) ? $username : '' }}"
                    required autofocus autocomplete="username"
                    @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>

                @error('username')
                    <p class="gateway-error" id="username-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="gateway-field">
                <label class="gateway-label" for="password">New Password</label>
                <input class="gateway-input" id="password" name="password" type="password"
                    required autocomplete="new-password"
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>

                @error('password')
                    <p class="gateway-error" id="password-error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="gateway-field">
                <label class="gateway-label" for="password_confirmation">Confirm New Password</label>
                <input class="gateway-input" id="password_confirmation" name="password_confirmation" type="password"
                    required autocomplete="new-password">
            </div>

            <button class="gateway-submit" type="submit">Reset Password</button>
        </form>

        <p class="gateway-footer"><a class="gateway-link" href="{{ route('login') }}">Back to sign in</a></p>
    </section>
</x-guest-layout>
