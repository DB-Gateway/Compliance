<x-guest-layout>
    <section class="gateway-auth-card">
        <div class="gateway-brand">
            <div class="gateway-logo-wrap">
                <img src="{{ asset('images/gateway-logo.png') }}" alt="Gateway Logo">
            </div>

            <h1>GATEWAY</h1>
            <p>SECURE ACCOUNT SETUP</p>
        </div>

        <p class="gateway-sign-in-text">
            Create your personal password to activate your account.
        </p>

        @if (session('warning'))
        <div class="gateway-error" style="margin: 0 0 18px;">
            {{ session('warning') }}
        </div>
        @endif

        <form method="POST" action="{{ route('password.change.update') }}">
            @csrf
            @method('PUT')

            <div class="gateway-field">
                <label class="gateway-label" for="current_password">Temporary Password</label>
                <input class="gateway-input" id="current_password" type="password" name="current_password" required
                    autofocus autocomplete="current-password" placeholder="Enter your temporary password">

                @error('current_password')
                <p class="gateway-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="gateway-field">
                <label class="gateway-label" for="password">New Password</label>
                <input class="gateway-input" id="password" type="password" name="password" required
                    autocomplete="new-password" placeholder="Minimum of 8 characters">

                @error('password')
                <p class="gateway-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="gateway-field">
                <label class="gateway-label" for="password_confirmation">Confirm New Password</label>
                <input class="gateway-input" id="password_confirmation" type="password" name="password_confirmation"
                    required autocomplete="new-password" placeholder="Re-enter your new password">
            </div>

            <button class="gateway-submit" type="submit">
                UPDATE PASSWORD
            </button>
        </form>

        <div style="margin-top: 12px;">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="gateway-submit" style="background: #24364d;">Log Out</button>
            </form>
        </div>

        <div class="gateway-footer">
            For security, your temporary password can only be used once.
        </div>
    </section>
</x-guest-layout>
