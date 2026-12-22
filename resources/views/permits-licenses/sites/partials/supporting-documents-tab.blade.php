@php
    $uploadErrors = $errors->getBag('uploadSupportingDocuments');
    $canUpload = (bool) $site->company?->is_active && ! $dealerClosed;
    $allUploaded = $supportingUploadedCount === $supportingTotalCount;
    $savedDocs = collect($supportingCorporateDocs)->mapWithKeys(fn (array $doc): array => [
        $doc['key'] => $doc['available'] ? [
            'file_name' => $doc['file_name'],
            'preview_url' => $doc['preview_url'],
            'download_url' => $doc['download_url'],
        ] : null,
    ])->all();
    $initialFiles = array_map(fn (?array $doc): string => $doc['file_name'] ?? '', $savedDocs);
@endphp

@if ($uploadErrors->any())
    <x-ui.toast variant="error" title="Upload could not be completed" :messages="$uploadErrors->all()" :duration="0" />
@endif

<x-ui.document-reads section="supporting" :record="$site->dealerApplication?->id" />
<div class="pl-permits-main">
    <x-ui.panel id="supporting-other-docs-upload" variant="dossier" class="pl-supporting-docs scroll-mt-4"
        title="DND documents" title-id="required-dnd-documents-title"
        aria-labelledby="required-dnd-documents-title" data-upload-state="{{ $allUploaded ? 'completed' : 'incomplete' }}">
        <x-slot:icon><x-icons.file-text width="18" height="18" /></x-slot:icon>
        <x-slot:actions>
            <div class="pl-permit-panel-badges">
                <x-ui.badge :variant="$allUploaded ? 'resolved' : 'pending'" size="sm" class="dd-completed-tabular">
                    {{ $supportingUploadedCount }} / {{ $supportingTotalCount }} Files
                </x-ui.badge>
            </div>
        </x-slot:actions>

        @unless ($canUpload)
            <p class="mb-3 text-sm text-[var(--ui-ink-muted)]">
                {{ $dealerClosed ? 'Document uploads are paused while the dealer is closed.' : ($site->company ? 'This company is archived.' : 'A company must be assigned before you can upload documents.') }}
            </p>
        @endunless

        <form
            method="POST"
            action="{{ route('permits-licenses.sites.supporting-documents.store', $site) }}"
            enctype="multipart/form-data"
            data-document-upload
            class="grid gap-4"
            x-data="{
                saved: @js($savedDocs),
                files: @js($initialFiles),
                picked: {},
                get hasPicked() {
                    return Object.keys(this.picked).length > 0;
                },
                onFileChange(key, event) {
                    const file = event.target.files?.[0];
                    if (!file) return;
                    this.files[key] = file.name;
                    this.picked[key] = true;
                },
                onFileRemove(key, inputId) {
                    const input = document.getElementById(inputId);
                    const saved = this.saved[key];
                    input.value = '';
                    this.files[key] = saved?.file_name || '';
                    delete this.picked[key];
                    if (saved) {
                        this.$nextTick(() => input.closest('.dd-replaceable-upload').querySelector('.dd-dropzone-file-trigger').focus());
                    }
                },
                previewFile(key, inputId, title) {
                    const localFile = document.getElementById(inputId)?.files[0];
                    const file = localFile ? { file_name: localFile.name, blob: localFile } : this.saved[key];
                    if (file) this.$dispatch('company-document-preview', { ...file, title });
                },
            }"
        >
            @csrf
            <input type="hidden" name="applicant_company_id" value="{{ $site->company_id }}">

            <ul class="dd-parts-stack dd-company-document-list min-w-0" role="list">
                @foreach ($supportingCorporateDocs as $document)
                    @php
                        $inputId = 'supporting_corp_'.$document['key'];
                        $key = \Illuminate\Support\Js::from($document['key']);
                        $input = \Illuminate\Support\Js::from($inputId);
                        $previewTitle = $document['label'].($site->company?->legal_name ? ' — '.$site->company->legal_name : '');
                    @endphp
                    <li class="dd-part dd-part-flat dd-document-entry min-w-0">
                        @unless ($canUpload)
                        <div class="dd-part-head">
                            <h3 class="dd-part-title">{{ $document['label'] }}</h3>
                            <x-ui.badge :variant="$document['available'] ? 'resolved' : 'pending'" size="sm">
                                {{ $document['available'] ? 'On File' : 'Pending' }}
                            </x-ui.badge>
                        </div>
                        @endunless

                        <x-ui.file-dropzone
                            replaceable
                            :document-style="$canUpload"
                            :view-action="$canUpload"
                            download-icon-only
                            class="dd-dealer-document-upload"
                            :id="$inputId"
                            :name="'files['.$document['key'].']'"
                            :title="$document['label']"
                            :model="'files['.$key.']'"
                            :document-uploaded-expression="'files['.$key.']'"
                            accept=".pdf,.jpg,.jpeg,.png"
                            formats="PDF, JPG or PNG up to 10 MB"
                            :full="false"
                            :readonly="! $canUpload"
                            :register-on-change="false"
                            :download-url="'!picked['.$key.'] && saved['.$key.']?.download_url'"
                            :remove-when="'picked['.$key.']'"
                            :on-preview="'previewFile('.$key.', '.$input.', '.\Illuminate\Support\Js::from($previewTitle).')'"
                            :on-change="'onFileChange('.$key.', $event)'"
                            :on-remove="'onFileRemove('.$key.', '.$input.')'"
                        >
                            <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                            @if ($canUpload)
                                <x-slot:document-status>
                                    <x-ui.badge :variant="$document['available'] ? 'resolved' : 'pending'" size="sm" class="ml-2"
                                        x-show="!picked[{{ $key }}]">{{ $document['available'] ? 'On File' : 'Pending' }}</x-ui.badge>
                                </x-slot:document-status>
                            @endif
                        </x-ui.file-dropzone>
                    </li>
                @endforeach
            </ul>

            @if ($canUpload)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--ui-divider)] pt-3">
                    <p class="text-left text-xs text-[var(--ui-ink-muted)]">
                        Upload only documents related to <strong class="text-[var(--ui-ink-strong)]">{{ $site->operating_name }}</strong>
                        and its registered company, <strong class="text-[var(--ui-ink-strong)]">{{ $site->company->legal_name }}</strong>.
                    </p>
                    <x-ui.button type="submit" variant="primary" size="sm" disabled x-bind:disabled="!hasPicked">
                        <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                        Upload Selected Documents
                    </x-ui.button>
                </div>
            @endif
        </form>
    </x-ui.panel>
</div>

@include('permits-licenses.corporate-documents.preview')
