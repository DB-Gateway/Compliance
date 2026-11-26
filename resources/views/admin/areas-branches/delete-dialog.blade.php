<x-ui.dialog id="delete-branch" title="Delete Branch" eyebrow="BRANCH ADMINISTRATION"
    variant="danger" size="sm" aria-describedby="delete-branch-warning">
    <x-slot:icon>
        <x-icons.triangle-alert width="20" height="20" />
    </x-slot:icon>

    <x-ui.alert variant="warning" title="Permanently Delete Branch">
        <p id="delete-branch-warning">Delete <strong data-delete-branch-name>{{ $branch->name ?? '' }}</strong>? This action is permanent.</p>
    </x-ui.alert>

    <p class="mt-3 text-sm text-[var(--ui-ink-muted)]">
        Branches with user assignments must be set to Inactive instead.
    </p>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close autofocus>Cancel</x-ui.button>
        <form method="POST" @isset($branch) action="{{ route('admin.branches.destroy', $branch) }}" @endisset>
            @csrf
            @method('DELETE')
            <x-ui.button variant="danger" :disabled="! isset($branch)" data-delete-branch-confirm>
                <x-slot:icon><x-icons.trash-2 width="16" height="16" /></x-slot:icon>
                Delete Branch
            </x-ui.button>
        </form>
    </x-slot:footer>
</x-ui.dialog>
