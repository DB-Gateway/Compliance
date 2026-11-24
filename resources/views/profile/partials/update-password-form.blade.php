<section>
    <form method="post" action="{{ route('password.update') }}" style="display: grid; gap: 16px;">
        @csrf
        @method('put')

        <x-ui.field :label="__('Current Password')" for="update_password_current_password" name="current_password" error-bag="updatePassword">
            <x-ui.input id="update_password_current_password" name="current_password" type="password" error-bag="updatePassword" autocomplete="current-password" />
        </x-ui.field>

        <x-ui.field :label="__('New Password')" for="update_password_password" name="password" error-bag="updatePassword">
            <x-ui.input id="update_password_password" name="password" type="password" error-bag="updatePassword" autocomplete="new-password" />
        </x-ui.field>

        <x-ui.field :label="__('Confirm Password')" for="update_password_password_confirmation" name="password_confirmation" error-bag="updatePassword">
            <x-ui.input id="update_password_password_confirmation" name="password_confirmation" type="password" error-bag="updatePassword" autocomplete="new-password" />
        </x-ui.field>

        <div style="display: flex; align-items: center; gap: 12px;">
            <x-ui.button type="submit" variant="primary">{{ __('Save') }}</x-ui.button>

            @if (session('status') === 'password-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    style="margin: 0; font-size: 13px; color: #475569;"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>
