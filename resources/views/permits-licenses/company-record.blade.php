<x-app-layout :page-title="$company->documentFolderName().' — Documents'">
    <x-slot:topbar-header>
        <h1 class="ui-page-header-title">{{ $company->documentFolderName() }}</h1>
    </x-slot:topbar-header>

    <x-ui.dnd-reads record="files" />
    <div class="pl-proto-page">
        <div class="pl-proto-nav-row">
            <x-ui.button variant="secondary" :href="auth()->user()->isSystemAdministrator() ? route('admin.documents.index') : route('dnd.documents.index', ['company' => $company->id])">Back to Documents Directory</x-ui.button>
            @if ($canUpload)
                <x-ui.button data-dialog-open="uploadCorporateDocDialog">Upload document</x-ui.button>
            @endif
        </div>
        @if (session('success'))
            <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
        @endif
        <x-ui.panel title="Company details" :subtitle="$company->legal_address">
            <p>{{ $company->documentAcronym() }} · {{ $company->is_active ? 'Active company' : 'Read-only archive' }}</p>
        </x-ui.panel>
        <section class="pl-proto-doc-grid" aria-label="Corporate documents">
            @foreach ($documentTypes as $key => $label)
                @php
                    $versions = $company->corporateDocuments->where('document_type', $key);
                    $current = $versions->firstWhere('is_current', true);
                @endphp
                <article class="pl-proto-doc-card {{ $current ? 'is-completed' : 'is-pending' }}">
                    <h2 class="pl-proto-doc-title">{{ $label }}</h2>
                    @if ($current)
                        <p class="pl-proto-filename">{{ $current->downloadName() }}</p>
                        <p class="pl-doc-caption">Current version {{ $current->version_number }} · {{ $current->created_at->timezone('Asia/Manila')->format('F j, Y') }}</p>
                    @else
                        <p class="pl-doc-body">No current document on file.</p>
                    @endif
                    @foreach ($versions as $version)
                        <div class="pl-proto-card-footer" @if ($version->hasStoredFile()) data-dnd-file="{{ $version->id }}" @endif>
                            <span class="pl-doc-caption">v{{ $version->version_number }} · {{ $version->document_label }}</span>
                            @if (Storage::disk('local')->exists($version->file_path))
                                <button type="button" class="dd-inline-action-link" x-data
                                    @click="$dispatch('company-document-preview', @js([
                                        'title' => $label.' — '.$company->documentFolderName(),
                                        'file_name' => $version->downloadName(),
                                        'preview_url' => route('corporate-documents.download', [$version, 'preview' => 1]),
                                        'download_url' => route('corporate-documents.download', $version),
                                    ]))">Preview</button>
                                <a class="dd-inline-action-link" href="{{ route('corporate-documents.download', $version) }}">Download</a>
                            @else
                                <span>File unavailable</span>
                            @endif
                        </div>
                    @endforeach
                </article>
            @endforeach
        </section>
        @if ($canUpload)
            @include('permits-licenses.corporate-documents.upload', ['uploadAction' => route('permits-licenses.company-documents.store', $company), 'fixedCompany' => $company, 'uploadErrors' => $errors->getBag('uploadCorporateDocument')])
        @endif
    </div>
    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
