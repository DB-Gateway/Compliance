@php
    $uploadErrors = $errors->getBag('uploadSupportingDocuments');
    $canUpload = $site->company?->is_active;
@endphp

<x-ui.panel variant="dossier" title="Required documents for DND">
    <x-slot:icon>
        <x-icons.file-text width="18" height="18" />
    </x-slot:icon>

    @if ($uploadErrors->any())
        <x-ui.alert variant="error" title="Upload could not be completed" :messages="$uploadErrors->all()" class="mb-3" />
    @endif

    @unless ($canUpload)
        <p class="mb-3 text-sm text-[var(--ui-ink-muted)]">
            {{ $site->company ? 'This company is archived.' : 'A company must be assigned before you can upload documents.' }}
        </p>
    @endunless

    <form id="supporting-other-docs-upload" method="POST" action="{{ route('permits-licenses.sites.supporting-documents.store', $site) }}"
        enctype="multipart/form-data" class="grid gap-4" x-data="{ picked: {} }">
        @csrf

        <ul class="grid min-w-0 gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($supportingCorporateDocs as $document)
                @php
                    $inputId = 'supporting_corp_'.$document['key'];
                    $fileModel = 'picked.'.$document['key'];
                @endphp
                <li class="grid min-w-0 content-start gap-3 rounded-lg border border-[var(--ui-border)] p-3">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <h3 class="text-sm font-semibold">{{ $document['label'] }}</h3>
                        <x-ui.badge :variant="$document['available'] ? 'resolved' : 'pending'" size="sm">
                            {{ $document['available'] ? 'On File · v'.$document['version'] : 'Pending' }}
                        </x-ui.badge>
                    </div>

                    @if ($document['available'])
                        <div class="flex flex-wrap items-center gap-2 rounded-md bg-[var(--ui-surface-subtle)] px-2.5 py-2 text-xs">
                            <p class="min-w-0 [overflow-wrap:anywhere] font-medium">{{ $document['file_name'] }}</p>
                            <div class="dd-repo-row-actions">
                                <button type="button" class="dd-view-pdf-btn"
                                    aria-label="Preview {{ $document['label'] }}"
                                    @click="$dispatch('company-document-preview', @js([
                                        'title' => $document['label'].' — '.$site->company?->legal_name,
                                        'file_name' => $document['file_name'],
                                        'preview_url' => $document['preview_url'],
                                        'download_url' => $document['download_url'],
                                    ]))">
                                    <x-icons.eye width="13" height="13" class="text-[var(--ui-crimson-600)]" />
                                    <span>View</span>
                                </button>
                                <a class="dd-view-pdf-btn dd-repo-row-download" href="{{ $document['download_url'] }}" aria-label="Download {{ $document['label'] }}">
                                    <x-icons.download width="13" height="13" class="text-[var(--ui-crimson-600)]" />
                                    <span>{{ Str::endsWith(Str::lower($document['file_name']), '.pdf') ? 'PDF' : 'Download' }}</span>
                                </a>
                            </div>
                        </div>
                    @endif

                    @if ($canUpload)
                        <x-ui.file-dropzone
                            :id="$inputId"
                            :name="'files['.$document['key'].']'"
                            :title="($document['available'] ? 'Replace ' : 'Upload ').$document['label']"
                            :model="$fileModel"
                            accept=".pdf,.jpg,.jpeg,.png"
                            formats="PDF, JPG or PNG up to 10 MB"
                            :full="false"
                            :compact="true"
                            :preview="false"
                            :on-change="$fileModel.' = $event.target.files[0]?.name ?? \'\';'"
                            :on-remove="$fileModel.' = \'\'; document.getElementById('.\Illuminate\Support\Js::from($inputId).').value = \'\';'"
                        >
                            <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                        </x-ui.file-dropzone>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($canUpload)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--ui-divider)] pt-3">
                <p class="text-left text-xs text-[var(--ui-ink-muted)]">
                    Note: <em>Upload only documents for {{ $site->company->legal_name }}.</em>
                </p>
                <x-ui.button type="submit" variant="primary" size="sm" x-bind:disabled="!Object.values(picked).some(Boolean)">
                    <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                    Upload Selected Documents
                </x-ui.button>
            </div>
        @endif
    </form>
</x-ui.panel>

@include('permits-licenses.corporate-documents.preview')
