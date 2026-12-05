<x-ui.dialog id="accountActionDialog" title="Confirm Account Change" size="sm" aria-describedby="account-action-message">
    <form method="POST" data-user-account-action>
        @csrf
        <input type="hidden" name="_method" value="PATCH" disabled>
        <input type="hidden" name="account_status" disabled>
        <input type="hidden" name="expected_account_status" disabled>
        <input type="hidden" name="expected_system_role" disabled>

        <p id="account-action-message"></p>
        <div class="mt-5 flex flex-wrap justify-end gap-2">
            <x-ui.button type="button" variant="secondary" data-dialog-close autofocus>Cancel</x-ui.button>
            <x-ui.button>Confirm</x-ui.button>
        </div>
    </form>
</x-ui.dialog>
