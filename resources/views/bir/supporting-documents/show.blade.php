@php
    $uploadErrors = $errors->getBag('uploadSupportingDocuments');
    $removeErrors = $errors->getBag('removeSupportingDocument');
    $uploadState = $savedFile ? 'completed' : ($lackingSupportingDocKeys !== [] ? 'incomplete' : null);
    $inputId = 'supporting_corp_'.$documentKey;
    $previewTitle = $company ? $documentLabel.' — '.$company->legal_name : $documentLabel;
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-ui.document-reads section="supporting" :record="$dealerApplication->id" />
    <x-slot:topbar-header>
        <div class="flex min-w-0 items-center gap-3">
            <x-ui.back-button :href="route('bir.supporting-documents.index')" label="BIR Documents" />
            <h1 class="gateway-topbar-title truncate">{{ $dealerName }}</h1>
            <x-ui.badge variant="info" size="sm">{{ $dealerApplication->reference_code }}</x-ui.badge>
        </div>
    </x-slot:topbar-header>

    <div class="grid gap-4">
        @if (session('success'))
            <x-ui.toast variant="success" :title="session('success')" />
        @endif
        @if ($uploadErrors->any())
            <x-ui.toast variant="error" title="Upload could not be completed" :messages="$uploadErrors->all()" :duration="0" />
        @endif
        @if ($removeErrors->any())
            <x-ui.toast variant="error" title="Financial Statement could not be removed" :messages="$removeErrors->all()" :duration="0" />
        @endif

        <div x-data="{
                saved: @js($savedFile),
                title: @js($previewTitle),
                picked: null,
                editing: @js($canUpload && $savedFile && ($uploadErrors->any() || $removeErrors->any())),
                get fileName() {
                    return this.picked?.name || this.saved?.file_name || '';
                },
                previewFile() {
                    const file = this.picked ? { file_name: this.picked.name, blob: this.picked } : this.saved;
                    if (file) this.$dispatch('company-document-preview', { ...file, title: this.title });
                },
                clearPickedFile() {
                    document.getElementById(@js($inputId)).value = '';
                    this.picked = null;
                },
                removeFile() {
                    if (this.picked) {
                        this.clearPickedFile();
                        return;
                    }
                    this.$refs.removeStatementDialog.showModal();
                },
                cancelEdit() {
                    this.clearPickedFile();
                    this.editing = false;
                    this.$nextTick(() => this.$refs.editStatement.focus());
                },
            }">
            <x-ui.panel id="supporting-other-docs-upload" variant="dossier"
                class="bir-financial-statement pl-supporting-docs scroll-mt-4 [&_.dd-completed-section-heading]:w-full"
                :title="$documentLabel" :subtitle="$company?->legal_name" title-id="financial-statement-title"
                aria-labelledby="financial-statement-title" :data-upload-state="$uploadState">
                <x-slot:icon><x-icons.file-text width="18" height="18" /></x-slot:icon>
                <x-slot:actions>
                    <x-ui.badge :variant="$savedFile ? 'resolved' : 'pending'" size="sm">
                        {{ $savedFile ? 'On File · v'.$savedFile['version'] : 'Pending' }}
                    </x-ui.badge>
                    @if ($canUpload && $savedFile)
                        <x-ui.button type="button" size="sm" variant="secondary" class="ml-auto"
                            data-bir-statement-edit x-ref="editStatement" x-show="!editing" x-cloak
                            aria-controls="financial-statement-upload-form"
                            @click="editing = true; $nextTick(() => $refs.uploadForm.querySelector('[title=Replace]')?.focus())">
                            <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                            Edit
                        </x-ui.button>
                    @endif
                </x-slot:actions>

                @unless ($canUpload)
                    <p class="mb-3 text-sm text-[var(--ui-ink-muted)]">
                        @if (! $company)
                            A company must be assigned before you can upload a Financial Statement.
                        @elseif (! $company->is_active)
                            This company is archived.
                        @else
                            This dealer is closed.
                        @endif
                    </p>
                @endunless

                <form method="POST" action="{{ route('bir.supporting-documents.store', $dealerApplication) }}"
                    enctype="multipart/form-data" class="dd-document-entry grid min-w-0 gap-4"
                    id="financial-statement-upload-form" x-ref="uploadForm">
                    @csrf
                    <input type="hidden" name="applicant_company_id" value="{{ $company?->id }}">

                    <x-ui.file-dropzone
                        replaceable document-style view-action download-icon-only
                        class="dd-dealer-document-upload"
                        :id="$inputId"
                        :name="'files['.$documentKey.']'"
                        :title="$documentLabel"
                        model="fileName"
                        document-uploaded-expression="fileName"
                        accept=".pdf,.jpg,.jpeg,.png"
                        formats="PDF, JPG or PNG up to 10 MB"
                        :full="false"
                        :readonly="! $canUpload"
                        locked-when="saved && !editing"
                        :register-on-change="false"
                        download-url="!picked && saved?.download_url"
                        on-preview="previewFile()"
                        on-change="if ($event.target.files.length && (!saved || editing)) picked = $event.target.files[0]"
                        on-remove="removeFile()"
                    >
                        <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                    </x-ui.file-dropzone>

                    @if ($canUpload)
                        <div class="flex justify-end gap-2 border-t border-[var(--ui-divider)] pt-3" x-show="!saved || editing" x-cloak>
                            @if ($savedFile)
                                <x-ui.button type="button" variant="secondary" size="sm" @click="cancelEdit()">Cancel</x-ui.button>
                            @endif
                            <x-ui.button type="submit" variant="primary" size="sm" disabled x-bind:disabled="!picked">
                                <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                                Upload Financial Statement
                            </x-ui.button>
                        </div>
                    @endif
                </form>

                @if ($canUpload && $savedFile)
                    <x-ui.dialog id="remove-financial-statement" x-ref="removeStatementDialog" title="Remove Financial Statement?" variant="danger">
                        <p>
                            @if ($savedFile['shared'])
                                This removes the company-wide statement from all dealers using it.
                            @else
                                This removes the current statement for {{ $dealerName }}.
                            @endif
                            The filed version stays in document history.
                        </p>
                        <x-slot:footer>
                            <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                            <form method="POST" action="{{ route('bir.supporting-documents.destroy', $dealerApplication) }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="applicant_company_id" value="{{ $company->id }}">
                                <input type="hidden" name="document_id" value="{{ $savedFile['id'] }}">
                                <x-ui.button type="submit" variant="danger" name="confirm" value="1">Remove Financial Statement</x-ui.button>
                            </form>
                        </x-slot:footer>
                    </x-ui.dialog>
                @endif
            </x-ui.panel>
        </div>
    </div>

    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
