@php
    $current = $crumbs[array_key_last($crumbs)];
    $parent = count($crumbs) > 1 ? $crumbs[count($crumbs) - 2] : null;
    $searchLabel = $storage || $customFolder
        ? 'Search this folder'
        : ($year === 'photos' ? 'Search photos' : ($year !== null ? "Search documents in {$year}" : "Search {$folderType} folders and files"));
    $companyRoot = $folderType === 'company';
    $allSections ??= \App\Services\Dnd\DocumentDirectory::SECTIONS;
    $storageFoldersHeading ??= 'DND folders';
    $storagePanelTitle ??= 'DND storage';
    $canCreateCompany ??= $companyRoot;
    $storageTypes ??= \App\Models\DocumentStorageItem::TYPES;
    $dealerHeader ??= $dealerApplication ? [
        'name' => $site->operating_name ?: 'Untitled Dealer Entry',
        'reference' => $dealerApplication->reference_code,
        'ownership' => $site->property_tenure === \App\Models\Site::TENURE_OWNED ? 'Owned' : 'Lease',
        'company_name' => $company->legal_name,
        'address' => $site->lease?->site_address,
    ] : null;
    $isDealerView = (bool) ($dealerApplication ?? ($dealerHeader !== null));
    $permanentCount = $folders->filter(fn (array $item): bool => !empty($item['is_permanent']))->count();
    $folderCount = $companyRoot
        ? $folders->whereNotNull('dealer_count')->count()
        : $folders->count() - $permanentCount;
    $customCount = $companyRoot ? $folders->count() - $folderCount : $permanentCount;
    $sortOptions = [
        'name_asc' => [$isDealerView && !$year && !$storage ? 'Sort by year, oldest first' : 'Sort by name, A–Z', 'chevron-down', 'rotate-180'],
        'name_desc' => [$isDealerView && !$year && !$storage ? 'Sort by year, newest first' : 'Sort by name, Z–A', 'chevron-down', ''],
    ];
    if (!$isDealerView || $year || $storage) {
        $sortOptions['updated_desc'] = [$year ? 'Sort by most recently uploaded' : 'Sort by most recently updated', 'clock', ''];
    }
    if ($folderType === 'region') {
        $sortOptions['name_asc'][0] = 'Sort regions north to south';
        $sortOptions['name_desc'][0] = 'Sort regions south to north';
    }
@endphp

<x-app-layout :page-title="$crumbs[0]['name']">
    <x-slot:topbar-header>
        <h1 class="ui-page-header-title">{{ $crumbs[0]['name'] }}</h1>
    </x-slot:topbar-header>

    <div class="pl-proto-page grid gap-4" x-data="dndDocuments"
        @keydown.escape.window="if (contextMenuOpen) closeContextMenu(true); else if (!document.querySelector('dialog[open]')) clearSelection()"
        @contextmenu.window="openContextMenu($event)"
        @keydown="if ($event.key === 'ContextMenu' || ($event.shiftKey && $event.key === 'F10')) openContextMenu($event)"
        @resize.window="closeContextMenu()"
        @scroll.window.capture="closeContextMenu()"
        @click.window="if (!$event.target.closest('[data-directory-item], .dnd-item-actions, dialog')) clearSelection()"
        @pageshow.window="if ($event.persisted) window.location.reload()">
        @if ($errors->any() && (in_array(old('_method'), ['PATCH', 'DELETE']) || $errors->hasAny(['document_type', 'document_year', 'validity_date', 'reference_number', 'attachment', 'title'])))
            <x-ui.toast variant="error" :title="$errors->first()" />
        @endif
        @if (session('directory_status'))
            <x-ui.toast variant="success" :title="session('directory_status')" />
        @endif
        @fragment('filter-documents')
        <section class="pl-fm-panel dnd-document-directory" aria-label="{{ $crumbs[0]['name'] }}" data-filter-region="dnd-document-directory">
            <div class="pl-fm-header">
                <div class="pl-fm-breadcrumb-bar">
                    <nav class="pl-fm-breadcrumbs flex-wrap" aria-label="Folder path">
                        @if ($parent)
                            <a href="{{ $parent['url'] }}" class="pl-fm-back-btn" aria-label="Back to {{ $parent['name'] }}">
                                <x-icons.arrow-left width="15" height="15" />
                            </a>
                        @endif
                        @foreach ($crumbs as $crumb)
                            @unless ($loop->first)
                                <span class="pl-fm-crumb-sep" aria-hidden="true">/</span>
                            @endunless
                            @if ($loop->last)
                                <span class="pl-fm-crumb is-current" aria-current="location">
                                    @if ($loop->first)<x-icons.folder width="16" height="16" />@endif
                                    {{ $crumb['name'] }}
                                </span>
                            @else
                                <a href="{{ $crumb['url'] }}" class="pl-fm-crumb">
                                    @if ($loop->first)<x-icons.folder width="16" height="16" />@endif
                                    {{ $crumb['name'] }}
                                </a>
                            @endif
                        @endforeach
                        @if (!$files && !$customFolder && !$storage)
                            <span class="whitespace-nowrap text-xs text-[var(--ui-ink-muted)]">
                                {{ $folderCount }} {{ Str::plural($folderType, $folderCount) }}
                                @if ($customCount > 0)
                                    · {{ $customCount }} {{ Str::plural('folder', $customCount) }}
                                @endif
                            </span>
                        @endif
                    </nav>
                    <div class="flex shrink-0 items-center gap-2">
                        @if ($canStore)
                            @include('documents-directory.create-menu')
                        @endif
                        @include('permits-licenses.company-documents.view-toggle')
                    </div>
                </div>
                <form method="get" action="{{ $current['url'] }}" class="pl-fm-toolbar" aria-label="Search, filter, and sort documents">
                    @if ($storage)<input type="hidden" name="storage" value="{{ $storage }}">@endif
                    @if ($customFolder)<input type="hidden" name="custom_folder" value="{{ $customFolder->id }}">@endif
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    @unless ($showGroupSelect ?? ! $parent)
                        <input type="hidden" name="group" value="{{ $group }}">
                        @if ($groupFolder !== '')
                            <input type="hidden" name="folder" value="{{ $groupFolder }}">
                        @endif
                    @endunless
                    <div class="pl-fm-search-wrap">
                        <label for="dnd-documents-search" class="sr-only">{{ $searchLabel }}</label>
                        <span class="pl-fm-search-icon" aria-hidden="true"><x-icons.search width="15" height="15" /></span>
                        <x-ui.input id="dnd-documents-search" type="search" name="search" :value="$search"
                            :placeholder="$searchLabel.'…'" class="!pl-9" @input.debounce.350ms="$el.form.requestSubmit()" />
                    </div>
                    <div class="pl-fm-controls">
                        @if ($showGroupSelect ?? ! $parent)
                            <x-ui.filter-select id="dnd-documents-group" name="group" label="Group by"
                                all-label="Dealer" icon="filter" :options="$groupOptions" :value="$group"
                                :highlighted="$group !== 'dealer'" class="w-44 !flex-none [&>.ui-field-label]:sr-only"
                                @change="$el.closest('form').elements.namedItem('search').value = ''; $el.closest('form').requestSubmit()"
                            />
                        @endif
                        @if ($files)
                            <div class="pl-fm-select-wrap">
                                <label for="dnd-documents-section" class="sr-only">Filter by section</label>
                                <x-ui.select id="dnd-documents-section" name="section" @change="$el.form.requestSubmit()">
                                    <option value="">All sections</option>
                                    @foreach ($allSections as $key => $label)
                                        <option value="{{ $key }}" @selected($section === $key)>{{ $label }}</option>
                                    @endforeach
                                </x-ui.select>
                            </div>
                        @endif
                        <div class="pl-fm-view-toggle" role="group" aria-label="Sort items">
                            @foreach ($sortOptions as $value => [$label, $icon, $iconClass])
                                <button type="button" @class(['pl-fm-view-btn', 'is-active' => $sort === $value])
                                    aria-pressed="{{ $sort === $value ? 'true' : 'false' }}" aria-label="{{ $label }}" title="{{ $label }}"
                                    @click="$el.form.elements.namedItem('sort').value = @js($value); $el.form.requestSubmit()">
                                    <x-dynamic-component :component="'icons.'.$icon" width="15" height="15" :class="$iconClass" />
                                </button>
                            @endforeach
                        </div>
                        <button type="submit" class="sr-only">Search</button>
                        @if ($search !== '' || $section !== '')
                            <x-ui.button :href="$current['url']" size="sm" variant="secondary">Reset</x-ui.button>
                        @endif
                    </div>
                </form>
            </div>

            <div class="pl-fm-body">
                @if ($dealerHeader)
                    <header class="dr-overview pl-dealer-overview mb-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="pl-overview-title">{{ $dealerHeader['name'] }}</h2>
                            <span class="dr-site-chip pl-dealer-reference">{{ $dealerHeader['reference'] }}</span>
                            <span class="dr-site-chip" aria-label="Facility Ownership">
                                {{ $dealerHeader['ownership'] }}
                            </span>
                            @if (filled($dealerHeader['status_badge'] ?? null))
                                <x-ui.badge :variant="$dealerHeader['status_variant'] ?? 'neutral'" size="sm">
                                    {{ $dealerHeader['status_badge'] }}
                                </x-ui.badge>
                            @endif
                        </div>
                        <div class="dd-completed-overview-meta">
                            <span class="dr-company-name">{{ $dealerHeader['company_name'] }}</span>
                            @if ($address = $dealerHeader['address'] ?? null)
                                <span class="dd-completed-overview-location">
                                    <x-icons.map-pin width="14" height="14" aria-hidden="true" />
                                    <span>{{ $address }}</span>
                                </span>
                            @endif
                        </div>
                    </header>
                @endif
                @if ($files)
                    <div class="grid gap-3">
                        @foreach ($sections as $key => $label)
                            @include('documents-directory.section', ['sectionFiles' => $files->getCollection()->where('section', $key)])
                        @endforeach
                    </div>
                    @if ($files->hasPages())
                        <div class="mt-4">{{ $files->links() }}</div>
                    @endif
                @endif
                @php($hasPresetFolders = !empty($presetFolders) && $presetFolders->isNotEmpty())
                @if (!$files && $folders->isEmpty() && $storageFolders->isEmpty() && $storageFiles->isEmpty() && !$hasPresetFolders)
                    <div class="pl-fm-empty">
                        <p class="pl-fm-empty-title">
                            @if (($customFolder || $storage) && $search === '')
                                This folder is empty.
                            @elseif ($search !== '')
                                No folders match your search.
                            @elseif ($company && !$isDealerView)
                                No dealers in this company folder.
                            @else
                                No {{ Str::plural($folderType) }} in this folder.
                            @endif
                        </p>
                    </div>
                @else
                    @foreach ([$folders, $storageFolders] as $rows)
                        @if ($loop->last && $rows->isNotEmpty() && ($folders->isNotEmpty() || $files))
                            <h2 class="mb-3 mt-4 text-sm font-bold text-[var(--ui-ink-strong)]">{{ $storageFoldersHeading }}</h2>
                        @endif
                        @continue($rows->isEmpty())
                    <ul :class="viewMode === 'list' ? 'pl-fm-folder-list' : '{{ $parent ? 'pl-fm-subfolder-grid' : 'pl-fm-folder-grid' }}'">
                        @foreach ($rows as $folder)
                            @php($itemKey = 'folder-'.$folder['url'])
                            @php($properties = $folder['storage'] ?? ['title' => $folder['name'], 'type' => $folder['folder_type_label'] ?? ucfirst($folderType).' folder', 'company' => $folder['company'] ?? null, 'years' => $folder['year_span'] ?? null, 'dealers' => $folder['dealer_count'] ?? null])
                            @php($folderIcon = $folder['icon'] ?? 'folder')
                            <li class="pl-fm-folder-item min-w-0 flex flex-col" data-directory-item="{{ json_encode($properties) }}" data-directory-key="{{ $itemKey }}"
                                :class="{ 'is-selected': selected === @js($itemKey) }">
                                <a href="{{ $folder['url'] }}" class="flex-1 select-none"
                                    @click="if ($event.detail && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey) { $event.preventDefault(); selectItem(@js($itemKey)) }"
                                    @keydown.space.prevent="selectItem(@js($itemKey))"
                                    @dblclick.prevent="window.location.assign($el.href)"
                                    :class="viewMode === 'list' ? 'pl-fm-folder-row min-w-0 flex-1' : '{{ $parent ? 'pl-fm-subfolder-tile' : 'pl-fm-folder-tile' }}'">
                                    <span class="{{ $parent ? 'pl-fm-subfolder-icon' : 'pl-fm-folder-icon' }}" aria-hidden="true">
                                        <x-dynamic-component :component="'icons.'.$folderIcon" :width="$parent ? 20 : 36" :height="$parent ? 20 : 36" />
                                    </span>
                                    <span class="min-w-0 break-words">
                                        <span class="{{ $parent ? 'pl-fm-subfolder-name' : 'pl-fm-folder-name' }}">{{ $folder['name'] }}</span>
                                        @if (filled($folder['company'] ?? null))
                                            <span class="block text-xs text-[var(--ui-ink-muted)]">{{ $folder['company'] }}</span>
                                        @endif
                                    </span>
                                    @if (filled($folder['status_badge'] ?? null))
                                        <x-ui.badge :variant="$folder['status_variant'] ?? 'neutral'" size="sm" class="ml-auto shrink-0">
                                            {{ $folder['status_badge'] }}
                                        </x-ui.badge>
                                    @elseif (isset($folder['item_count_label']))
                                        <span class="ml-auto shrink-0 text-xs text-[var(--ui-ink-muted)]">
                                            {{ $folder['item_count_label'] }}
                                        </span>
                                    @elseif (isset($folder['dealer_count']))
                                        <span class="shrink-0 text-xs text-[var(--ui-ink-muted)]"
                                            :class="viewMode === 'list' ? 'ml-auto' : ''">
                                            {{ $folder['dealer_count'] }} {{ Str::plural('dealer', $folder['dealer_count']) }}
                                        </span>
                                    @elseif (isset($folder['year_span']))
                                        <span class="shrink-0 text-xs text-[var(--ui-ink-muted)]"
                                            :class="viewMode === 'list' ? 'ml-auto' : ''">{{ $folder['year_span'] }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @endforeach
                    @if ($hasPresetFolders)
                        <div @class(['mt-6' => $folders->isNotEmpty() || $storageFolders->isNotEmpty() || $files])>
                            <h2 class="mb-3 text-sm font-bold text-[var(--ui-ink-strong)]">{{ $presetSectionTitle ?? 'LTO Presets' }}</h2>
                            <ul :class="viewMode === 'list' ? 'pl-fm-folder-list' : 'pl-fm-subfolder-grid'">
                                @foreach ($presetFolders as $presetFolder)
                                    @php($presetItemKey = 'preset-folder-'.$presetFolder['url'])
                                    @php($presetProps = ['title' => $presetFolder['name'], 'type' => $presetFolder['folder_type_label'] ?? 'LTO Presets folder'])
                                    @php($presetIcon = $presetFolder['icon'] ?? 'folder')
                                    <li class="pl-fm-folder-item min-w-0 flex flex-col" data-directory-item="{{ json_encode($presetProps) }}" data-directory-key="{{ $presetItemKey }}"
                                        :class="{ 'is-selected': selected === @js($presetItemKey) }">
                                        <a href="{{ $presetFolder['url'] }}" class="flex-1 select-none"
                                            @click="if ($event.detail && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey) { $event.preventDefault(); selectItem(@js($presetItemKey)) }"
                                            @keydown.space.prevent="selectItem(@js($presetItemKey))"
                                            @dblclick.prevent="window.location.assign($el.href)"
                                            :class="viewMode === 'list' ? 'pl-fm-folder-row min-w-0 flex-1' : 'pl-fm-subfolder-tile'">
                                            <span class="pl-fm-subfolder-icon" aria-hidden="true">
                                                <x-dynamic-component :component="'icons.'.$presetIcon" width="20" height="20" />
                                            </span>
                                            <span class="min-w-0 break-words">
                                                <span class="pl-fm-subfolder-name">{{ $presetFolder['name'] }}</span>
                                            </span>
                                            @if (isset($presetFolder['item_count_label']))
                                                <span class="ml-auto shrink-0 text-xs text-[var(--ui-ink-muted)]">
                                                    {{ $presetFolder['item_count_label'] }}
                                                </span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($storageFiles->isNotEmpty())
                        <div @class(['mt-3' => $files || $folders->isNotEmpty() || $storageFolders->isNotEmpty()])>
                            @include('documents-directory.section', ['key' => 'storage', 'label' => $storagePanelTitle, 'sectionFiles' => $storageFiles])
                        </div>
                    @endif
                @endif
            </div>
            @if ($canCreateCompany)
                @include('dnd.documents.create-company-dialog')
            @endif
            @if ($canStore)
                @include('documents-directory.storage-dialogs')
            @endif
            @if (!empty($canArchive))
                @include('documents-directory.archive-dialog')
            @endif
            @include('documents-directory.item-actions')
            @include('documents-directory.item-dialogs')
        </section>
        @endfragment
        @if ($files || $canStore || $storageFiles->isNotEmpty())
            <x-ui.file-preview-dialog @close="uploadedFilePreview = {}" />
        @endif
    </div>
</x-app-layout>
