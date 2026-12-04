@php
    $sectionKeys = collect($sections)->map(fn ($section) => collect($section['items'])->pluck('key')->values());
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <div class="pl-permit-page grid w-full gap-4" x-data="salesSupportLtoApplication(@js($sectionKeys), @js((object) $saved->all()))">
        <header class="dr-overview pl-dealer-overview">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <h1>{{ $dealership['operating_name'] }}</h1>
                    <span class="dr-site-chip pl-dealer-reference">{{ $dealership['reference_code'] }}</span>
                    <span class="dr-site-chip">{{ $dealership['facility_classification'] }}</span>
                </div>
                <nav aria-label="LTO workflow" class="ml-auto flex flex-wrap items-center justify-end gap-2">
                    <a href="{{ route('sales-support.applications.index') }}" class="ui-btn ui-btn-sm ui-btn-primary" aria-current="page">
                        <span>New Application</span>
                        <span class="ui-badge ui-badge-sm" :class="percent === 100 ? 'ui-badge-resolved' : 'ui-badge-in-progress'"
                            x-text="ready + '/{{ count($sections) }}'"></span>
                    </a>
                    <a href="{{ route('sales-support.renewals.index') }}" class="ui-btn ui-btn-sm ui-btn-secondary">LTO Renewal</a>
                </nav>
            </div>
            <div class="flex items-center justify-between gap-2">
                <p class="flex min-w-0 items-start gap-1.5">
                    <x-icons.map-pin width="14" height="14" class="mt-0.5 shrink-0" aria-hidden="true" />
                    <span>{{ $dealership['address'] }}</span>
                </p>
            </div>
        </header>

        <div role="status" aria-live="polite" x-show="notice" x-cloak>
            <x-ui.alert variant="success"><span x-text="notice"></span></x-ui.alert>
        </div>
        <div class="pl-permits-workspace">
            <div class="pl-permits-main">
                @foreach ($sections as $id => $section)
                    <x-ui.panel variant="dossier" id="section-{{ $id }}" class="dd-section-panel" x-bind:class="{
                            'is-selected': activeSection === '{{ $id }}',
                            'is-completed-section': status('{{ $id }}') === 'Completed',
                            'is-incomplete-section': status('{{ $id }}') === 'In progress'
                        }"
                        @click="activeSection = '{{ $id }}'"
                        @focusin="activeSection = '{{ $id }}'"
                        :title="$section['title']" title-id="{{ $id }}-heading" tabindex="-1">
                        <x-slot:icon>
                            <x-dynamic-component :component="'icons.'.$section['icon']" width="18" height="18" />
                        </x-slot:icon>
                        <x-slot:actions>
                            <div class="pl-permit-panel-badges">
                                <span class="ui-badge ui-badge-sm" :class="{
                                    'ui-badge-resolved': status('{{ $id }}') === 'Completed',
                                    'ui-badge-in-progress': status('{{ $id }}') === 'In progress',
                                    'ui-badge-pending': status('{{ $id }}') === 'Not started'
                                }">
                                    <span class="ui-badge-dot" aria-hidden="true"></span>
                                    <span x-text="status('{{ $id }}')"></span>
                                </span>
                            </div>
                        </x-slot:actions>

                        @php($sharedSave = $id === 'secretary-certificate')
                        <div class="dd-parts-stack" @if ($sharedSave) x-data="ltoDocumentGroup" :aria-busy="savingGroup" @endif>
                            @foreach ($section['items'] as $item)
                                @include('sales-support.applications.partials.draft-item', ['sharedSave' => $sharedSave])
                            @endforeach
                            @if ($sharedSave)
                                <div class="pl-permit-actions-row">
                                    <p role="status" class="text-sm" x-text="groupMessage" x-show="groupMessage" x-cloak></p>
                                    <div class="pl-permit-actions-end">
                                        <x-ui.button type="button" variant="primary" size="sm"
                                            @click="saveSelectedDocuments($root)" x-bind:disabled="savingGroup">
                                            <x-icons.upload width="13" height="13" />
                                            <span x-text="savingGroup ? 'Saving…' : 'Save &amp; Upload'">Save &amp; Upload</span>
                                        </x-ui.button>
                                    </div>
                                </div>
                            @endif
                        </div>
                        @unless ($loop->last)
                            @php($nextId = array_keys($sections)[$loop->index + 1])
                            <div class="pl-permit-actions-end" x-show="status('{{ $id }}') === 'Completed'" x-cloak>
                                <x-ui.button type="button" variant="secondary" size="sm" @click.stop="focusSection('{{ $nextId }}')">
                                    Next <x-icons.arrow-right width="13" height="13" />
                                </x-ui.button>
                            </div>
                        @endunless
                    </x-ui.panel>
                @endforeach
            </div>
            @include('sales-support.applications.partials.lifecycle-rail')
        </div>
    </div>
    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
