<x-ui.dialog id="removeDealerDocumentDialog" x-ref="additionalDocumentRemoveDialog" title="Remove Document"
    description="Select the added documents to remove from this dealer." size="sm" variant="danger"
    :dismissible="false" @cancel="if (isSubmitting) $event.preventDefault()">
    <form id="remove-dealer-document-form" @submit.prevent="removeAdditionalDocuments()">
        <fieldset x-bind:disabled="isSubmitting">
            <legend class="ui-field-label mb-2">Documents to remove</legend>
            <div class="grid max-h-64 gap-2 overflow-y-auto">
                <template x-for="item in documents.additional_documents" :key="item.id">
                    <label class="ui-confirmation-row">
                        <input type="checkbox" class="rounded border-slate-400" x-bind:value="item.id"
                            x-model="selectedAdditionalDocumentIds" @change="additionalDocumentRemovalError = ''">
                        <span class="min-w-0 break-words">
                            <span class="block font-semibold" x-text="item.name"></span>
                            <span class="block text-xs text-[var(--ui-ink-muted)]" x-show="item.file_name" x-text="item.file_name"></span>
                        </span>
                    </label>
                </template>
            </div>
            <p class="ui-field-error mt-2" role="alert" x-show="additionalDocumentRemovalError"
                x-text="additionalDocumentRemovalError" x-cloak></p>
        </fieldset>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSubmitting" autofocus>Cancel</x-ui.button>
        <x-ui.button type="submit" variant="danger" form="remove-dealer-document-form"
            x-bind:aria-busy="isSubmitting" x-bind:disabled="isSubmitting || !selectedAdditionalDocumentIds.length">
            <span x-text="isSubmitting ? 'Removing…' : 'Remove selected'">Remove selected</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
