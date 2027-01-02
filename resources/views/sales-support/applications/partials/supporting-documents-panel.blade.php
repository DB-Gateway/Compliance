<x-ui.panel
    variant="dossier"
    id="section-supporting-documents"
    class="dd-section-panel"
    x-bind:class="sectionPanelClasses('supporting-documents')"
    @focusin="activeLifecycleStep = 'supporting-documents'"
    title="Supporting Documents"
    title-id="supporting-documents-heading"
>
    <x-slot:icon>
        <x-icons.scroll-text width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span class="ui-badge ui-badge-sm" :class="stepBadgeClass(supportingDocsStepStatus)">
            <span class="ui-badge-dot" aria-hidden="true"></span>
            <span x-text="supportingSavedCount === {{ count($supportingDocuments) }} ? 'Completed' : (supportingSavedCount > 0 ? supportingSavedCount + '/{{ count($supportingDocuments) }}' : 'Pending')">Pending</span>
        </span>
    </x-slot:actions>

    <form
        class="pl-permit-form"
        :class="{ 'is-readonly': !docsEditing }"
        @submit.prevent="saveSupportingDocs()"
    >
        <div class="dd-parts-stack">
            @foreach ($supportingDocuments as $doc)
                @php
                    $inputId = 'lto-doc-input-'.$doc['key'];
                    $model = "docs.{$doc['key']}";
                @endphp
                <section class="pl-permit-subpart" id="lto-doc-{{ $doc['key'] }}" aria-label="{{ $doc['label'] }}">
                    <div class="pl-permit-subpart-head">
                        <h3 class="pl-permit-subpart-title">{{ $doc['label'] }}</h3>
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="isDocComplete('{{ $doc['key'] }}') ? 'ui-badge-resolved' : ({{ $model }} ? 'ui-badge-in-progress' : 'ui-badge-cancelled')"
                        >
                            <span class="ui-badge-dot" aria-hidden="true"></span>
                            <span x-text="isDocComplete('{{ $doc['key'] }}') ? 'Saved' : ({{ $model }} ? 'Unsaved' : 'Pending')">Pending</span>
                        </span>
                    </div>

                    <div x-show="docsEditing || Boolean({{ $model }})">
                        <x-ui.file-dropzone
                            replaceable
                            :id="$inputId"
                            :name="'supporting_documents['.$doc['key'].']'"
                            :title="'Upload '.$doc['label']"
                            :subtitle="$doc['hint']"
                            :model="$model"
                            accept=".pdf,.jpg,.jpeg,.png"
                            formats="PDF, JPG or PNG"
                            :full="false"
                            :on-preview="'previewLocalFile('.\Illuminate\Support\Js::from($inputId).', '.\Illuminate\Support\Js::from($doc['label']).', '.$model.')'"
                            :on-change="'if ($event.target.files.length) { registerLocalFile('.\Illuminate\Support\Js::from($inputId).', $event.target.files[0]); '.$model.' = $event.target.files[0].name; }'"
                            :on-remove="'clearLocalPreview('.\Illuminate\Support\Js::from($inputId).'); '.$model.' = \'\'; const el = document.getElementById('.\Illuminate\Support\Js::from($inputId).'); if (el) el.value = \'\';'"
                        />
                    </div>

                    <div
                        class="dd-dropzone-file-row is-compact"
                        x-show="!docsEditing && !Boolean({{ $model }})"
                        x-cloak
                    >
                        <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                            <x-icons.file-text width="15" height="15" />
                            <span>Not uploaded</span>
                        </span>
                    </div>
                </section>
            @endforeach
        </div>

        <div class="pl-permit-actions-row ui-sticky-section-actions mt-4">
            <span class="text-xs text-[var(--ui-ink-muted)]" x-show="docsEditing">
                <strong class="font-semibold tabular-nums text-[var(--ui-ink-strong)]" x-text="supportingUploadedCount + '/{{ count($supportingDocuments) }}'">0/{{ count($supportingDocuments) }}</strong> attached
            </span>

            <div class="pl-permit-actions-end">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="md"
                    x-show="!docsEditing"
                    x-cloak
                    @click="editSupportingDocs()"
                >
                    <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                    Edit
                </x-ui.button>

                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    x-show="docsEditing && docsSaved"
                    x-cloak
                    @click="cancelSupportingDocs()"
                >
                    Cancel
                </x-ui.button>

                <x-ui.button
                    type="submit"
                    variant="primary"
                    size="sm"
                    x-show="docsEditing"
                >
                    <span x-text="docsSaved ? 'Save Changes' : 'Save & Upload'">Save &amp; Upload</span>
                </x-ui.button>
            </div>
        </div>
    </form>
</x-ui.panel>
