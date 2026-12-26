<x-ui.dialog id="storage-rename" title="Rename" size="sm">
    <form id="storage-rename-form" method="post" x-bind:action="actionItem.url">
        @csrf
        @method('PATCH')
        <x-ui.field label="Name" for="storage-new-title" required>
            <x-ui.input id="storage-new-title" name="title" x-model="newTitle" maxlength="120" required autofocus />
        </x-ui.field>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" @click="$el.closest('dialog').close()">Cancel</x-ui.button>
        <x-ui.button form="storage-rename-form" x-bind:disabled="!newTitle.trim() || newTitle.trim() === actionItem.title">Rename</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

<x-ui.dialog id="storage-delete" title="Delete item?" size="sm">
    <form id="storage-delete-form" method="post" x-bind:action="actionItem.deleteUrl || actionItem.evidenceUrl || actionItem.url">
        @csrf
        @method('DELETE')
        <input type="hidden" name="confirm" value="1">
        <input type="hidden" name="revision" :value="actionItem.revision">
        <p class="break-words">Permanently delete <strong x-text="actionItem.filename || actionItem.title"></strong>?</p>
        <p class="mt-2" x-show="actionItem.evidenceUrl">The attachment will be removed from <span x-text="actionItem.workflowLabel || 'Dealer Development'"></span> and the Documents Directory.</p>
        <p class="mt-2">This action cannot be undone.</p>
        <label x-show="actionItem.sharedLease" class="mt-3 flex items-start gap-2 text-sm">
            <input type="checkbox" name="confirm_shared" value="1" :required="!!actionItem.sharedLease">
            <span>I understand this removes the attachment for every dealer linked to this lease.</span>
        </label>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" autofocus @click="$el.closest('dialog').close()">Cancel</x-ui.button>
        <x-ui.button form="storage-delete-form">Delete</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

<x-ui.dialog id="storage-replace" title="Replace file?" size="md">
    <form id="storage-replace-form" method="post" enctype="multipart/form-data"
        x-bind:action="actionItem.evidenceUrl || actionItem.replaceUrl" class="grid gap-4">
        @csrf
        @method('PATCH')
        <input type="hidden" name="revision" :value="actionItem.revision">
        <p class="break-words">Choose a replacement for <strong x-text="actionItem.filename"></strong>. <span x-show="actionItem.evidenceUrl || actionItem.sharedCompany">The new file will appear in <span x-text="actionItem.workflowLabel || 'Dealer Development'"></span> and the Documents Directory.</span></p>
        <div x-data="{ isDirty: false }">
            <x-ui.file-dropzone id="evidence-replacement" name="attachment" model="replacementFile" title="Choose replacement file"
                on-change="replacementFile = $event.target.files[0]?.name || ''; replacementConfirmed = false"
                accept=".pdf,.jpg,.jpeg,.png" formats="PDF, PNG or JPEG up to 10 MB" :preview="false" :replaceable="true" :required="true" />
        </div>
        <label x-show="replacementFile" x-cloak class="flex items-start gap-2.5 text-sm">
            <input type="checkbox" name="confirm" value="1" x-model="replacementConfirmed" required class="mt-0.5">
            <span>I understand that replacing this file permanently deletes the current attachment. This action cannot be undone.</span>
        </label>
        <label x-show="actionItem.sharedLease" class="flex items-start gap-2.5 text-sm">
            <input type="checkbox" name="confirm_shared" value="1" :required="!!actionItem.sharedLease" class="mt-0.5">
            <span>I understand this replaces the attachment for every dealer linked to this lease.</span>
        </label>
        <label x-show="actionItem.sharedCompany" class="flex items-start gap-2.5 text-sm">
            <input type="checkbox" name="confirm_shared" value="1" :required="!!actionItem.sharedCompany" class="mt-0.5">
            <span>I understand this replaces this corporate document for every dealer under this legal company.</span>
        </label>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" @click="$el.closest('dialog').close()">Cancel</x-ui.button>
        <x-ui.button form="storage-replace-form" x-bind:disabled="!replacementFile || !replacementConfirmed">Replace file</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

<x-ui.dialog id="storage-properties" title="Properties" size="md">
    <dl class="grid gap-3 text-sm">
        @foreach (['title' => 'Name', 'type' => 'Type', 'company' => 'Company', 'reference' => 'Reference', 'years' => 'Years', 'dealers' => 'Dealers', 'filename' => 'Original file', 'size' => 'Size', 'created' => 'Created', 'modified' => 'Modified'] as $field => $caption)
            <div class="grid grid-cols-[8rem_minmax(0,1fr)] gap-3" x-show="actionItem.{{ $field }} != null">
                <dt class="text-[var(--ui-ink-muted)]">{{ $caption }}</dt>
                <dd class="break-words" x-text="actionItem.{{ $field }}"></dd>
            </div>
        @endforeach
    </dl>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" @click="$el.closest('dialog').close()">Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
