@php
    $sortOptions = [
        'name_asc' => ['Sort by name, A–Z', 'chevron-down', 'rotate-180'],
        'name_desc' => ['Sort by name, Z–A', 'chevron-down', ''],
        'updated_desc' => ['Sort by most recently updated', 'clock', ''],
    ];
    $folderCount = $folders->count();
@endphp

<x-app-layout page-title="Documents Directory">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Documents Directory</h1>
    </x-slot:topbar-header>

    <div class="pl-proto-page grid gap-4" x-data="dndDocuments"
        @keydown.escape.window="if (contextMenuOpen) closeContextMenu(true); else if (!document.querySelector('dialog[open]')) clearSelection()"
        @contextmenu.window="openContextMenu($event)"
        @keydown="if ($event.key === 'ContextMenu' || ($event.shiftKey && $event.key === 'F10')) openContextMenu($event)"
        @resize.window="closeContextMenu()"
        @scroll.window.capture="closeContextMenu()"
        @click.window="if (!$event.target.closest('[data-directory-item], .dnd-item-actions, dialog')) clearSelection()"
        @pageshow.window="if ($event.persisted) window.location.reload()">
        @fragment('filter-documents')
        <section class="pl-fm-panel dnd-document-directory" aria-label="Documents Directory" data-filter-region="dnd-document-directory">
            <div class="pl-fm-header">
                <div class="pl-fm-breadcrumb-bar">
                    <nav class="pl-fm-breadcrumbs flex-wrap" aria-label="Folder path">
                        <span class="pl-fm-crumb is-current" aria-current="location">
                            <x-icons.folder width="16" height="16" />
                            Documents Directory
                        </span>
                        <span class="whitespace-nowrap text-xs text-[var(--ui-ink-muted)]">
                            {{ $folderCount }} {{ Str::plural('account', $folderCount) }}
                        </span>
                    </nav>
                    <div class="flex shrink-0 items-center gap-2">
                        @include('permits-licenses.company-documents.view-toggle')
                    </div>
                </div>
                <form method="get" action="{{ route('admin.documents.index') }}" class="pl-fm-toolbar" aria-label="Search, filter, and sort documents">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <div class="pl-fm-search-wrap">
                        <label for="dnd-documents-search" class="sr-only">Search account folders</label>
                        <span class="pl-fm-search-icon" aria-hidden="true"><x-icons.search width="15" height="15" /></span>
                        <x-ui.input id="dnd-documents-search" type="search" name="search" :value="$search"
                            placeholder="Search account folders…" class="!pl-9" @input.debounce.350ms="$el.form.requestSubmit()" />
                    </div>
                    <div class="pl-fm-controls">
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
                        @if ($search !== '')
                            <x-ui.button :href="route('admin.documents.index')" size="sm" variant="secondary">Reset</x-ui.button>
                        @endif
                    </div>
                </form>
            </div>

            <div class="pl-fm-body">
                @if ($folders->isEmpty())
                    <div class="pl-fm-empty">
                        <p class="pl-fm-empty-title">
                            {{ $search !== '' ? 'No account folders match your search.' : 'No account folders available.' }}
                        </p>
                    </div>
                @else
                    <ul :class="viewMode === 'list' ? 'pl-fm-folder-list' : 'pl-fm-folder-grid'">
                        @foreach ($folders as $folder)
                            @php($itemKey = 'folder-'.$folder['url'])
                            @php($properties = ['title' => $folder['name'], 'type' => 'Account folder', 'dealers' => $folder['dealer_count']])
                            <li class="pl-fm-folder-item min-w-0 flex flex-col" data-directory-item="{{ json_encode($properties) }}" data-directory-key="{{ $itemKey }}"
                                :class="{ 'is-selected': selected === @js($itemKey) }">
                                <a href="{{ $folder['url'] }}" class="flex-1 select-none"
                                    @click="if ($event.detail && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey) { $event.preventDefault(); selectItem(@js($itemKey)) }"
                                    @keydown.space.prevent="selectItem(@js($itemKey))"
                                    @dblclick.prevent="window.location.assign($el.href)"
                                    :class="viewMode === 'list' ? 'pl-fm-folder-row min-w-0 flex-1' : 'pl-fm-folder-tile'">
                                    <span class="pl-fm-folder-icon" aria-hidden="true">
                                        <x-icons.folder width="36" height="36" />
                                    </span>
                                    <span class="min-w-0 break-words">
                                        <span class="pl-fm-folder-name">{{ $folder['name'] }}</span>
                                    </span>
                                    <span class="shrink-0 text-xs text-[var(--ui-ink-muted)]"
                                        :class="viewMode === 'list' ? 'ml-auto' : ''">
                                        {{ $folder['dealer_count'] }} {{ Str::plural('dealer', $folder['dealer_count']) }}
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @include('documents-directory.item-actions')
            @include('documents-directory.item-dialogs')
        </section>
        @endfragment
    </div>
</x-app-layout>
