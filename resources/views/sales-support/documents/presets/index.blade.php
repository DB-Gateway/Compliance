@php
    $current = $crumbs[array_key_last($crumbs)];
    $parent = count($crumbs) > 1 ? $crumbs[count($crumbs) - 2] : null;
    $presetCount = $presets->count();
    $sortOptions = [
        'name_asc' => ['Sort by name, A–Z', 'chevron-down', 'rotate-180'],
        'name_desc' => ['Sort by name, Z–A', 'chevron-down', ''],
        'updated_desc' => ['Sort by most recently updated', 'clock', ''],
    ];
    $searchPlaceholder = $isRepresentative
        ? 'Search authorized representatives, designations, addresses, or IDs…'
        : 'Search corporate secretaries, certificates, or IDs…';
@endphp

<x-app-layout :page-title="$folder['name']">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Documents Directory</h1>
    </x-slot:topbar-header>

    <div class="pl-proto-page grid gap-4"
        x-data="dndDocuments"
        @pageshow.window="if ($event.persisted) window.location.reload()">

        <x-ui.form-errors :toast="true" />
        @if (session('directory_status'))
            <x-ui.toast variant="success" :title="session('directory_status')" />
        @endif

        <section class="pl-fm-panel dnd-document-directory" aria-label="{{ $folder['name'] }}">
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
                                    {{ $crumb['name'] }}
                                </span>
                            @else
                                <a href="{{ $crumb['url'] }}" class="pl-fm-crumb">
                                    @if ($loop->first)<x-icons.folder width="16" height="16" />@endif
                                    {{ $crumb['name'] }}
                                </a>
                            @endif
                        @endforeach
                        <span class="whitespace-nowrap text-xs text-[var(--ui-ink-muted)]">
                            {{ $presetCount }} {{ Str::plural('preset', $presetCount) }}
                        </span>
                    </nav>
                    <div class="flex shrink-0 items-center gap-2">
                        <x-ui.button type="button" size="sm" variant="primary" @click="$dispatch('lto-preset-open-create')">
                            <x-icons.plus width="15" height="15" />
                            New Preset
                        </x-ui.button>
                        @include('permits-licenses.company-documents.view-toggle')
                    </div>
                </div>

                <form method="get" action="{{ $current['url'] }}" class="pl-fm-toolbar" aria-label="Search and sort presets">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <div class="pl-fm-search-wrap">
                        <label for="lto-presets-search" class="sr-only">Search presets</label>
                        <span class="pl-fm-search-icon" aria-hidden="true"><x-icons.search width="15" height="15" /></span>
                        <x-ui.input id="lto-presets-search" type="search" name="search" :value="$search"
                            :placeholder="$searchPlaceholder" class="!pl-9" @input.debounce.350ms="$el.form.requestSubmit()" />
                    </div>
                    <div class="pl-fm-controls">
                        <div class="pl-fm-view-toggle" role="group" aria-label="Sort presets">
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
                            <x-ui.button :href="$current['url']" size="sm" variant="secondary">Reset</x-ui.button>
                        @endif
                    </div>
                </form>
            </div>

            <div class="pl-fm-body">
                <x-ui.dealer-overview heading-tag="h2" class="mb-4" :title="$folder['name']">
                    <x-slot:chips>
                        <span class="dr-site-chip">LTO Presets</span>
                    </x-slot:chips>
                    <p class="text-xs text-[var(--ui-ink-muted)]">{{ $folder['description'] }}</p>
                </x-ui.dealer-overview>

                @if ($presets->isEmpty())
                    <div class="pl-fm-empty">
                        <p class="pl-fm-empty-title">
                            {{ $search !== '' ? 'No presets match your search.' : 'No presets saved yet.' }}
                        </p>
                        @if ($search === '')
                            <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Click <strong>New Preset</strong> to add a reusable profile and ID documents.</p>
                        @endif
                    </div>
                @else
                    <div class="grid gap-3">
                        @foreach ($presets as $preset)
                            @php
                                $presetFiles = collect();
                                if (! $isRepresentative && $preset['secretary_certificate']) {
                                    $presetFiles->push($preset['secretary_certificate']);
                                }
                                foreach ($preset['id_documents'] as $idDoc) {
                                    $presetFiles->push($idDoc);
                                }
                            @endphp
                            <section aria-labelledby="lto-preset-{{ $preset['id'] }}"
                                class="min-w-0 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface)]">
                                <header class="flex flex-wrap items-center justify-between gap-3 rounded-t-xl border-b border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <span class="pl-fm-subfolder-icon shrink-0" aria-hidden="true">
                                            <x-dynamic-component :component="'icons.'.$folder['icon']" width="17" height="17" />
                                        </span>
                                        <h3 id="lto-preset-{{ $preset['id'] }}" class="truncate text-sm font-bold text-[var(--ui-ink-strong)]">{{ $preset['name'] }}</h3>
                                        @if ($preset['is_default'])
                                            <x-ui.badge variant="neutral" size="sm">Default</x-ui.badge>
                                        @endif
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <x-ui.button type="button" size="sm" variant="secondary"
                                            aria-label="Edit {{ $preset['name'] }}"
                                            :data-preset="json_encode($preset)"
                                            @click="$dispatch('lto-preset-open-edit', JSON.parse($el.dataset.preset))">
                                            <x-icons.pencil width="14" height="14" />
                                            Edit
                                        </x-ui.button>
                                        <x-ui.button type="button" size="sm" variant="ghost"
                                            class="!text-[var(--ui-status-danger)]"
                                            aria-label="Delete {{ $preset['name'] }}"
                                            :data-preset="json_encode($preset)"
                                            @click="$dispatch('lto-preset-open-delete', JSON.parse($el.dataset.preset))">
                                            <x-icons.trash-2 width="14" height="14" />
                                            Delete
                                        </x-ui.button>
                                    </div>
                                </header>

                                <div class="grid gap-4 p-4">
                                    @if ($isRepresentative)
                                        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 md:grid-cols-3">
                                            <div class="min-w-0">
                                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Authorized Representative</dt>
                                                <dd class="mt-0.5 text-sm font-medium text-[var(--ui-ink-strong)]">{{ $preset['name'] }}</dd>
                                            </div>
                                            <div class="min-w-0">
                                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Designation</dt>
                                                <dd class="mt-0.5 text-sm text-[var(--ui-ink)]">{{ $preset['designation'] ?: '—' }}</dd>
                                            </div>
                                            <div class="min-w-0">
                                                <dt class="text-[11px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Residential Address</dt>
                                                <dd class="mt-0.5 text-sm text-[var(--ui-ink)]">{{ $preset['residential_address'] ?: '—' }}</dd>
                                            </div>
                                        </dl>
                                    @elseif (! $preset['secretary_certificate'])
                                        <p class="text-xs text-[var(--ui-ink-muted)]">
                                            Secretary's Certificate not uploaded yet · Click <strong>Edit</strong> to attach one.
                                        </p>
                                    @endif

                                    {{-- List View (matches existing Documents Directory file-list layout) --}}
                                    <ul class="pl-fm-table-wrap m-0" x-show="viewMode === 'list'" x-cloak>
                                        @foreach ($presetFiles as $doc)
                                            @include('sales-support.documents.presets.attachment-chip', [
                                                'doc' => $doc,
                                                'presetName' => $preset['name'],
                                                'mode' => 'list',
                                            ])
                                        @endforeach
                                    </ul>

                                    {{-- Grid View (matches existing Documents Directory file-tile layout) --}}
                                    <ul class="pl-fm-file-grid m-0" x-show="viewMode === 'grid'">
                                        @foreach ($presetFiles as $doc)
                                            @include('sales-support.documents.presets.attachment-chip', [
                                                'doc' => $doc,
                                                'presetName' => $preset['name'],
                                                'mode' => 'grid',
                                            ])
                                        @endforeach
                                    </ul>
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        @include('sales-support.documents.presets.preset-modal')
        <x-ui.file-preview-dialog @close="uploadedFilePreview = {}" />
    </div>
</x-app-layout>
