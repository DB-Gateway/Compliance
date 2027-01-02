<x-ui.dialog
    id="ltoRemoveDocumentDialog"
    size="sm"
    variant="danger"
    :dismissible="false"
    aria-labelledby="ltoRemoveDocumentDialog-title"
    aria-describedby="ltoRemoveDocumentDialog-description"
    @close="pendingDocumentRemoval = null"
>
    <x-slot:icon>
        <x-icons.triangle-alert width="19" height="19" />
    </x-slot:icon>
    <x-slot:header>
        <h2 id="ltoRemoveDocumentDialog-title" class="ui-dialog-title">Remove uploaded document?</h2>
    </x-slot:header>
    <p id="ltoRemoveDocumentDialog-description" class="m-0 text-[var(--ui-ink-muted)]">
        Remove <strong class="break-words text-[var(--ui-ink-strong)]" x-text="pendingDocumentRemoval?.fileName || 'this file'"></strong>
        from <span x-text="pendingDocumentRemoval?.label || 'this section'"></span>?
        Click <strong>Save &amp; Upload</strong> to apply this removal.
    </p>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" autofocus @click="cancelDocumentRemoval()">Cancel</x-ui.button>
        <x-ui.button type="button" variant="danger" @click="confirmDocumentRemoval()">Remove Document</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
