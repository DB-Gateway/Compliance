@php($filePrefix = \App\Models\DealerApplication::ADDITIONAL_DOCUMENT_FILE_PREFIX)

<div id="section-additional-documents" class="dd-part dd-parts-stack dd-company-document-list" role="group"
    aria-label="Additional documents" x-show="documents.additional_documents.length" x-cloak>
    <template x-for="item in documents.additional_documents" :key="item.id">
        <section class="dd-part dd-part-flat dd-document-entry" :aria-labelledby="'dd-additional-heading-' + item.id">
            <div class="dd-part-head sr-only">
                <h3 class="dd-part-title break-words" :id="'dd-additional-heading-' + item.id" x-text="item.name"></h3>
            </div>

            <div class="dd-part-box">
                <x-ui.file-dropzone confirm-removal
                    :id="$filePrefix" indexed indexed-by="item.id" replaceable document-style document-title-expression="item.name" view-action class="dd-dealer-document-upload"
                    title="Attachment" upload-label="Upload File" model="item.file_name"
                    accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG up to 10 MB"
                    locked-when="sectionLocked" download-icon-only download-when-locked
                    :file-error="'documentFileErrors['.\Illuminate\Support\Js::from($filePrefix).' + item.id]'"
                    :on-preview="'openUploadedFileModal('.\Illuminate\Support\Js::from($filePrefix).' + item.id, item.file_name, item.name)'"
                    on-change="onAdditionalDocumentFileSelected(item, $event)"
                >
                    <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                </x-ui.file-dropzone>

                <div class="dd-part-grid-2" x-show="item.has_validity || item.has_document_number">
                    <div class="ui-field" x-show="item.has_validity">
                        <label class="ui-field-label" :for="'dd-additional-validity-' + item.id">Validity</label>
                        <x-ui.input type="date" x-bind:id="'dd-additional-validity-' + item.id" x-model="item.validity"
                            data-dd-additional-document-field x-bind:disabled="sectionLocked" @input="isDirty = true" />
                    </div>
                    <div class="ui-field" x-show="item.has_document_number">
                        <label class="ui-field-label" :for="'dd-additional-number-' + item.id">Document Number</label>
                        <x-ui.input placeholder="e.g., DOC-2026-001" x-bind:id="'dd-additional-number-' + item.id" x-model="item.document_number"
                            data-dd-additional-document-field x-bind:disabled="sectionLocked" @input="isDirty = true" maxlength="100" />
                    </div>
                </div>
            </div>
        </section>
    </template>
</div>
