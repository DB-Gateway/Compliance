@php
    $companyUrl = route('permits-licenses.company-documents.index', ['company' => $company->id]);
    $dealerRoute = 'permits-licenses.company-documents.dealer';
    $dealerParams = ['company' => $company, 'dealerApplication' => $application];
    $dealerUrl = route($dealerRoute, $dealerParams);
    $sectionName = $sections[$section] ?? null;
@endphp

<x-app-layout :page-title="($sectionName ?? $dealerName).' — Documents'">
    <x-slot:topbar-header>
        <h1 class="ui-page-header-title">{{ $sectionName ?? $dealerName }}</h1>
    </x-slot:topbar-header>

    <div class="pl-proto-page" x-data="companyFolderView" @pageshow.window="if ($event.persisted) restoreView()">
        <section class="pl-fm-panel" aria-label="Completed dealer folder">
            <div class="pl-fm-header">
                <div class="pl-fm-breadcrumb-bar">
                    <nav class="pl-fm-breadcrumbs" aria-label="Folder path">
                        <a class="pl-fm-back-btn" href="{{ $sectionName ? $dealerUrl : $companyUrl }}" aria-label="Back to parent folder">
                            <x-icons.arrow-left width="15" height="15" />
                        </a>
                        <a class="pl-fm-crumb" href="{{ route('permits-licenses.company-documents.index') }}">Documents</a>
                        <span class="pl-fm-crumb-sep" aria-hidden="true">/</span>
                        <a class="pl-fm-crumb" href="{{ $companyUrl }}">{{ $company->documentFolderName() }}</a>
                        <span class="pl-fm-crumb-sep" aria-hidden="true">/</span>
                        @if ($sectionName)
                            <a class="pl-fm-crumb" href="{{ $dealerUrl }}">{{ $dealerName }}</a>
                            <span class="pl-fm-crumb-sep" aria-hidden="true">/</span>
                            <span class="pl-fm-crumb is-current" aria-current="location">{{ $sectionName }}</span>
                        @else
                            <span class="pl-fm-crumb is-current" aria-current="location">{{ $dealerName }}</span>
                        @endif
                    </nav>
                    @include('permits-licenses.company-documents.view-toggle')
                </div>
            </div>

            <div class="pl-fm-body">
                @if (!$sectionName)
                    <ul :class="viewMode === 'grid' ? 'pl-fm-subfolder-grid' : 'pl-fm-folder-list'" aria-label="Dealer Development sections">
                        @foreach ($sections as $key => $name)
                            <li class="min-w-0">
                                <a :class="viewMode === 'grid' ? 'pl-fm-subfolder-tile' : 'pl-fm-folder-row'" class="h-full" href="{{ route($dealerRoute, $dealerParams + ['section' => $key]) }}">
                                    <span class="pl-fm-subfolder-icon" aria-hidden="true">
                                        <x-icons.folder width="20" height="20" />
                                    </span>
                                    <span class="pl-fm-subfolder-name">{{ $name }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @elseif (!$files)
                    <p class="pl-fm-empty-title m-0">No files on record for this section.</p>
                @else
                    <ul :class="viewMode === 'grid' ? 'pl-fm-file-grid' : 'grid grid-cols-1 gap-3'" aria-label="{{ $sectionName }} files">
                        @foreach ($files as $file)
                            @php
                                $canPreview = preg_match('/\.(pdf|png|jpe?g)$/i', $file['name']);
                                $preview = ['title' => $file['label'], 'file_name' => $file['name'], 'preview_url' => $file['preview_url']];
                            @endphp
                            <li class="min-w-0">
                                <button type="button" class="pl-fm-file-card h-full w-full text-left"
                                    @if ($canPreview)
                                        aria-label="Preview {{ $file['name'] }}" aria-haspopup="dialog"
                                        @click="$dispatch('company-document-preview', @js($preview))"
                                    @else
                                        disabled
                                    @endif>
                                    <span class="pl-fm-file-card-top">
                                        <span class="pl-fm-file-icon" aria-hidden="true"><x-icons.file-text width="18" height="18" /></span>
                                        <span class="pl-fm-file-meta">{{ strtoupper(pathinfo($file['name'], PATHINFO_EXTENSION)) }}</span>
                                    </span>
                                    <span class="pl-fm-file-title break-all">{{ $file['name'] }}</span>
                                    <span class="pl-fm-file-card-footer">
                                        <span class="pl-fm-file-meta">{{ $file['label'] }}</span>
                                        @if ($canPreview)
                                            <span class="pl-fm-icon-action" aria-hidden="true"><x-icons.eye width="15" height="15" /></span>
                                        @else
                                            <span class="pl-fm-file-meta">Preview unavailable</span>
                                        @endif
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    </div>

    @if ($files)
        @include('permits-licenses.corporate-documents.preview', ['previewOnly' => true])
    @endif
</x-app-layout>
