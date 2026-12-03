<x-ui.dialog id="verify-reset" title="Verify administrator password" size="sm" :open="$errors->has('reset_password')">
    <form method="POST" action="{{ route('admin.database.verify') }}">
        @csrf
        <x-ui.alert variant="warning" title="Permanent data loss" class="mb-4">
            Confirming the reset permanently deletes dealer entries, permits, company document versions, operational notifications, and uploaded files. Company folders, document-type folders, accounts, and audit history stay in place.
        </x-ui.alert>
        <x-ui.field label="Administrator password" for="reset-password" name="reset_password" required>
            <x-ui.input id="reset-password" name="password" type="password" autocomplete="current-password" required />
        </x-ui.field>
        <div class="ui-dialog-footer">
            <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
            <x-ui.button type="submit">Continue</x-ui.button>
        </div>
    </form>
</x-ui.dialog>
@if (session('reset_confirmation'))
    <x-ui.dialog id="confirm-reset" title="Reset all operational data?" size="sm" variant="danger" :open="true">
        <p>This permanently deletes dealer entries, permits, company document versions, operational notifications, and their uploaded files. Company folders, document-type folders, accounts, and audit history stay in place. Pause application writes before confirming.</p>
        <form method="POST" action="{{ route('admin.database.reset') }}">
            @csrf
            <input type="hidden" name="confirmation" value="{{ session('reset_confirmation') }}">
            <div class="ui-dialog-footer">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger">Confirm Reset</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>
@endif
