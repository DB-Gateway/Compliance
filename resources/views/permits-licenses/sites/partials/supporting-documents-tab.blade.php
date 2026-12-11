@php
    $uploadErrors = $errors->getBag('uploadSupportingDocuments');
    $canUpload = (bool) $site->company?->is_active;
    $savedDocs = collect($supportingCorporateDocs)->mapWithKeys(fn (array $doc): array => [
        $doc['key'] => $doc['available'] ? [
            'name' => $doc['file_name'],
            'preview_url' => $doc['preview_url'],
            'download_url' => $doc['download_url'],
        ] : null,
    ])->all();
    $initialFiles = collect($supportingCorporateDocs)->mapWithKeys(fn (array $doc): array => [
        $doc['key'] => $doc['available'] ? (string) $doc['file_name'] : '',
    ])->all();
@endphp

@if ($uploadErrors->any())
    <x-ui.toast variant="error" title="Upload could not be completed" :messages="$uploadErrors->all()" :duration="0" />
@endif

<section id="supporting-other-docs-upload" class="dd-completed-section dossier-section pl-supporting-docs scroll-mt-4"
    aria-labelledby="required-dnd-documents-title" data-upload-state="{{ $supportingUploadedCount === $supportingTotalCount ? 'completed' : 'incomplete' }}">
    <div class="dd-completed-section-summary dossier-panel-static">
        <div class="dd-completed-section-heading">
            <span class="dd-completed-section-icon" aria-hidden="true">
                <x-icons.file-text width="20" height="20" />
            </span>
            <h2 id="required-dnd-documents-title" class="dd-completed-section-title">Dealer development Documents</h2>
            <span class="dd-completed-badge {{ $supportingUploadedCount === $supportingTotalCount ? 'dd-completed-badge-success' : 'dd-completed-badge-neutral' }} dd-completed-badge-compact dd-completed-tabular">
                {{ $supportingUploadedCount }} / {{ $supportingTotalCount }} Files
            </span>
        </div>
    </div>

    <div class="dd-completed-section-body">
        @unless ($canUpload)
            <p class="mb-3 text-sm text-[var(--ui-ink-muted)]">
                {{ $site->company ? 'This company is archived.' : 'A company must be assigned before you can upload documents.' }}
            </p>
        @endunless

        <form
            method="POST"
            action="{{ route('permits-licenses.sites.supporting-documents.store', $site) }}"
            enctype="multipart/form-data"
            class="grid gap-4"
            x-data="{
                saved: @js($savedDocs),
                files: @js($initialFiles),
                picked: {},
                objectUrls: {},
                get hasPicked() {
                    return Object.values(this.picked).some(Boolean);
                },
                onFileChange(key, inputId, event) {
                    const file = event.target.files?.[0];
                    if (!file) return;
                    this.clearLocalPreview(inputId);
                    this.files[key] = file.name;
                    this.picked[key] = file.name;
                },
                onFileRemove(key, inputId) {
                    this.clearLocalPreview(inputId);
                    this.files[key] = '';
                    this.picked[key] = '';
                    const el = document.getElementById(inputId);
                    if (el) el.value = '';
                },
                previewFile(key, inputId, title) {
                    const input = document.getElementById(inputId);
                    const localFile = input?.files?.[0] || null;
                    if (localFile) {
                        this.clearLocalPreview(inputId);
                        const blobUrl = URL.createObjectURL(localFile);
                        this.objectUrls[inputId] = blobUrl;
                        window.dispatchEvent(new CustomEvent('company-document-preview', {
                            detail: {
                                title,
                                file_name: localFile.name,
                                preview_url: blobUrl,
                                download_url: blobUrl,
                            },
                        }));
                        return;
                    }
                    const savedDoc = this.saved[key];
                    if (savedDoc?.preview_url) {
                        window.dispatchEvent(new CustomEvent('company-document-preview', {
                            detail: {
                                title,
                                file_name: savedDoc.name || title,
                                preview_url: savedDoc.preview_url,
                                download_url: savedDoc.download_url || savedDoc.preview_url,
                            },
                        }));
                    }
                },
                clearLocalPreview(inputId) {
                    if (this.objectUrls[inputId]) {
                        URL.revokeObjectURL(this.objectUrls[inputId]);
                        delete this.objectUrls[inputId];
                    }
                },
                destroy() {
                    Object.keys(this.objectUrls).forEach((id) => this.clearLocalPreview(id));
                },
            }"
        >
            @csrf

            <ul class="grid min-w-0 gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($supportingCorporateDocs as $document)
                    @php
                        $inputId = 'supporting_corp_'.$document['key'];
                        $fileModel = 'files.'.$document['key'];
                        $previewTitle = $document['label'].($site->company?->legal_name ? ' — '.$site->company->legal_name : '');
                    @endphp
                    <li class="grid min-w-0 content-start gap-3 rounded-lg border border-[var(--ui-border)] p-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold">{{ $document['label'] }}</h3>
                            <x-ui.badge :variant="$document['available'] ? 'resolved' : 'pending'" size="sm">
                                {{ $document['available'] ? 'On File' : 'Pending' }}
                            </x-ui.badge>
                        </div>

                        <x-ui.file-dropzone
                            replaceable
                            :id="$inputId"
                            :name="'files['.$document['key'].']'"
                            :title="$canUpload ? 'Upload '.$document['label'] : $document['label']"
                            :model="$fileModel"
                            accept=".pdf,.jpg,.jpeg,.png"
                            formats="PDF, JPG or PNG up to 10 MB"
                            :full="false"
                            :readonly="! $canUpload"
                            :on-preview="'previewFile('.\Illuminate\Support\Js::from($document['key']).', '.\Illuminate\Support\Js::from($inputId).', '.\Illuminate\Support\Js::from($previewTitle).')'"
                            :on-change="'onFileChange('.\Illuminate\Support\Js::from($document['key']).', '.\Illuminate\Support\Js::from($inputId).', $event)'"
                            :on-remove="'onFileRemove('.\Illuminate\Support\Js::from($document['key']).', '.\Illuminate\Support\Js::from($inputId).')'"
                        >
                            <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                        </x-ui.file-dropzone>
                    </li>
                @endforeach
            </ul>

            @if ($canUpload)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--ui-divider)] pt-3">
                    <p class="text-left text-xs text-[var(--ui-ink-muted)]">
                        Note: <em>Upload only documents for {{ $site->company->legal_name }}.</em>
                    </p>
                    <x-ui.button type="submit" variant="primary" size="sm" x-bind:disabled="!hasPicked">
                        <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                        Upload Selected Documents
                    </x-ui.button>
                </div>
            @endif
        </form>
    </div>
</section>

@include('permits-licenses.corporate-documents.preview')
