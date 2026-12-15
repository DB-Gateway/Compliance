<x-ui.dialog id="addDealerDocumentDialog" x-ref="additionalDocumentDialog" title="Add Document" size="sm">
    <form id="add-dealer-document-form" class="grid gap-4" @submit.prevent="addAdditionalDocument()">
        <x-ui.field label="Document name" for="additional-document-name" required>
            <x-ui.input id="additional-document-name" x-ref="additionalDocumentName"
                placeholder="e.g., Certificate of Registration" x-model="newAdditionalDocument.name" @input="additionalDocumentNameError = ''"
                x-bind:aria-invalid="additionalDocumentNameError ? 'true' : null"
                aria-describedby="additional-document-name-error" maxlength="160" required autofocus />
            <p id="additional-document-name-error" class="ui-field-error" role="alert"
                x-show="additionalDocumentNameError" x-text="additionalDocumentNameError" x-cloak></p>
        </x-ui.field>

        <fieldset class="grid gap-2">
            <legend class="ui-field-label">Optional fields</legend>
            <label class="ui-confirmation-row">
                <input type="checkbox" class="rounded border-slate-400" x-model="newAdditionalDocument.has_validity">
                <span>Validity</span>
            </label>
            <label class="ui-confirmation-row">
                <input type="checkbox" class="rounded border-slate-400" x-model="newAdditionalDocument.has_document_number">
                <span>Document Number</span>
            </label>
        </fieldset>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button type="submit" form="add-dealer-document-form">Add Document</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
