@php
    $canUpload = (bool) $company?->is_active;
    $uploadErrors = $errors->getBag('uploadSupportingDocuments');
    $uploadState = $savedFile ? 'completed' : ($lackingSupportingDocKeys !== [] ? 'incomplete' : null);
    $inputId = 'supporting_corp_'.$documentKey;
    $previewTitle = $company ? $documentLabel.' — '.$company->legal_name : $documentLabel;
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-ui.document-reads section="supporting" :record="$dealerApplication->id" />
    <x-slot:topbar-header>
        <div class="flex min-w-0 items-center gap-3">
            <x-ui.back-button :href="route('bir.supporting-documents.index')" label="DND Documents" />
            <h1 class="gateway-topbar-title truncate">{{ $dealerName }}</h1>
            <x-ui.badge variant="info" size="sm">{{ $dealerApplication->reference_code }}</x-ui.badge>
        </div>
    </x-slot:topbar-header>

    <div class="grid gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif
        @if ($uploadErrors->any())
            <x-ui.alert variant="error" title="Upload could not be completed" :messages="$uploadErrors->all()" />
        @endif

        <x-ui.panel id="supporting-other-docs-upload" variant="dossier"
            class="pl-supporting-docs scroll-mt-4"
            :title="$documentLabel" :subtitle="$company?->legal_name" title-id="financial-statement-title"
            aria-labelledby="financial-statement-title" :data-upload-state="$uploadState">
            <x-slot:icon><x-icons.file-text width="18" height="18" /></x-slot:icon>
            <x-slot:actions>
                <x-ui.badge :variant="$savedFile ? 'resolved' : 'pending'" size="sm">
                    {{ $savedFile ? 'On File · v'.$savedFile['version'] : 'Pending' }}
                </x-ui.badge>
            </x-slot:actions>

            @unless ($canUpload)
                <p class="mb-3 text-sm text-[var(--ui-ink-muted)]">
                    {{ $company ? 'This company is archived.' : 'A company must be assigned before you can upload a Financial Statement.' }}
                </p>
            @endunless

            <form method="POST" action="{{ route('bir.supporting-documents.store', $dealerApplication) }}"
                enctype="multipart/form-data" class="dd-document-entry grid min-w-0 gap-4"
                x-data="{
                    saved: @js($savedFile),
                    title: @js($previewTitle),
                    picked: null,
                    get fileName() {
                        return this.picked?.name || this.saved?.file_name || '';
                    },
                    previewFile() {
                        const file = this.picked ? { file_name: this.picked.name, blob: this.picked } : this.saved;
                        if (file) this.$dispatch('company-document-preview', { ...file, title: this.title });
                    },
                    removePickedFile() {
                        const input = document.getElementById(@js($inputId));
                        input.value = '';
                        this.picked = null;
                        if (this.saved) {
                            this.$nextTick(() => input.closest('.dd-replaceable-upload').querySelector('.dd-dropzone-file-trigger').focus());
                        }
                    },
                }">
                @csrf
                <input type="hidden" name="applicant_company_id" value="{{ $company?->id }}">

                <x-ui.file-dropzone
                    replaceable
                    class="dd-dealer-document-upload"
                    :id="$inputId"
                    :name="'files['.$documentKey.']'"
                    :title="$documentLabel"
                    upload-label="Upload File"
                    model="fileName"
                    accept=".pdf,.jpg,.jpeg,.png"
                    formats="PDF, JPG or PNG up to 10 MB"
                    :full="false"
                    :readonly="! $canUpload"
                    :register-on-change="false"
                    download-url="!picked && saved?.download_url"
                    remove-when="picked"
                    on-preview="previewFile()"
                    on-change="if ($event.target.files.length) picked = $event.target.files[0]"
                    on-remove="removePickedFile()"
                >
                    <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                </x-ui.file-dropzone>

                @if ($canUpload)
                    <div class="flex justify-end border-t border-[var(--ui-divider)] pt-3">
                        <x-ui.button type="submit" variant="primary" size="sm" disabled x-bind:disabled="!picked">
                            <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                            Upload Financial Statement
                        </x-ui.button>
                    </div>
                @endif
            </form>
        </x-ui.panel>
    </div>

    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
