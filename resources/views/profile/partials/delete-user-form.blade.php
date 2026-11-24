<section style="display: grid; gap: 14px;">
    <p style="margin: 0; color: var(--ui-ink-muted); font-size: 13px; line-height: 1.55;">
        {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Before deleting your account, please download any data or information that you wish to retain.') }}
    </p>

    <div>
        <x-ui.button
            type="button"
            variant="danger"
            data-dialog-open="confirm-user-deletion-dialog"
        >{{ __('Delete Account') }}</x-ui.button>
    </div>

    <x-ui.dialog
        id="confirm-user-deletion-dialog"
        eyebrow="ACCOUNT DELETION"
        :title="__('Are you sure you want to delete your account?')"
        :description="__('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.')"
        variant="danger"
        :open="$errors->userDeletion->isNotEmpty()"
    >
        <x-slot:icon><x-icons.triangle-alert width="20" height="20" /></x-slot:icon>

        <form method="post" action="{{ route('profile.destroy') }}" id="delete-user-account-form">
            @csrf
            @method('delete')

            @error('account', 'userDeletion')
                <x-ui.validation-banner :message="$message" />
            @enderror

            <x-ui.field :label="__('Password')" for="password" name="password" error-bag="userDeletion" :required="true">
                <x-ui.input
                    id="password"
                    name="password"
                    type="password"
                    error-bag="userDeletion"
                    :placeholder="__('Password')"
                />
            </x-ui.field>

            <div class="ui-dialog-footer" style="margin: 18px -22px -18px;">
                <x-ui.button type="button" variant="secondary" data-dialog-close>
                    {{ __('Cancel') }}
                </x-ui.button>

                <x-ui.button type="submit" variant="danger">
                    {{ __('Delete Account') }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.dialog>
</section>
