@php
    $workspaceConfig = [
        'autoDate' => $autoDate,
        'dealership' => $dealership,
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $dealership['operating_name'] }}</h1>
    </x-slot:topbar-header>

    <div
        class="pl-permit-page lto-app-page grid w-full"
        x-data="salesSupportLtoApplication(@js($workspaceConfig))"
    >
        {{-- Company & Dealership Details (Same layout as Permits page, tailored for Sales Support) --}}
        <header class="dr-overview">
            <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="dr-site-icon" aria-hidden="true">
                            <x-icons.building-2 width="20" height="20" />
                        </span>
                        <div class="min-w-0">
                            <h1>{{ $dealership['operating_name'] }}</h1>
                            <p>{{ $dealership['legal_name'] }}</p>
                        </div>
                    </div>

                    <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                        <span class="dr-site-chip dr-site-chip-reference font-mono font-bold">
                            <x-icons.tag width="12" height="12" aria-hidden="true" />
                            {{ $dealership['reference_code'] }}
                        </span>
                        <span class="dr-site-chip bg-[var(--ui-cobalt-soft)] text-[var(--ui-cobalt-700)]">
                            {{ $dealership['facility_classification'] }}
                        </span>
                        <span class="dr-site-chip bg-[var(--ui-surface-subtle)]">
                            <x-icons.map-pin width="12" height="12" aria-hidden="true" />
                            {{ $dealership['location'] }}
                        </span>
                    </div>
                </div>

                <nav aria-label="LTO workflow" class="pl-header-options">
                    <a
                        href="{{ route('sales-support.applications.index') }}"
                        class="pl-header-option"
                        aria-current="page"
                    >
                        <x-icons.file-text width="15" height="15" aria-hidden="true" />
                        <span>New Application</span>
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="readyToSubmit ? 'ui-badge-resolved' : 'ui-badge-in-progress'"
                            x-text="checklistCompletedCount + '/' + checklistTotalCount"
                        >0/13</span>
                    </a>

                    <a
                        href="{{ route('sales-support.renewals.index') }}"
                        class="pl-header-option"
                    >
                        <x-icons.clock width="15" height="15" aria-hidden="true" />
                        <span>LTO Renewal</span>
                    </a>
                </nav>
            </div>
        </header>

        {{-- Inline Validation Toast Template --}}
        <template x-ref="validationToast">
            <div class="pl-part-toast" data-permit-validation role="alert">
                <div class="pl-part-toast-main">
                    <x-icons.triangle-alert width="15" height="15" aria-hidden="true" />
                    <span data-validation-message></span>
                </div>
                <button
                    type="button"
                    class="pl-part-toast-close"
                    aria-label="Dismiss notice"
                    @click="$el.closest('[data-permit-validation]').remove()"
                >
                    <x-icons.x width="13" height="13" />
                </button>
            </div>
        </template>

        {{-- Two-Column Workspace: Divided Panels (Left) + Sticky Processing Lifecycle Rail (Right) --}}
        <div class="pl-permits-workspace">
            <div class="pl-permits-main">
                @include('sales-support.applications.partials.checklist-panel')
                @include('sales-support.applications.partials.application-details-panel')
                @include('sales-support.applications.partials.supporting-documents-panel')
                @include('sales-support.applications.partials.photos-panel')
            </div>

            @include('sales-support.applications.partials.lifecycle-rail')
        </div>

        {{-- Existing GW-CMS Floating Toast Stack --}}
        <div
            class="dd-toast-stack"
            role="status"
            aria-live="polite"
            aria-atomic="true"
            x-show="toast.visible"
            x-transition.opacity.duration.180ms
            x-cloak
        >
            <div
                class="dd-toast-card"
                :class="{
                    'is-info': toast.tone === 'info',
                    'is-warning': toast.tone === 'warning'
                }"
            >
                <div style="flex: 1 1 auto; min-width: 0;">
                    <strong x-text="toast.title"></strong>
                    <span x-text="toast.message"></span>
                </div>
                <button
                    type="button"
                    class="ui-combobox-icon-btn"
                    aria-label="Dismiss notification"
                    @click="dismissToast()"
                >
                    <x-icons.x width="14" height="14" />
                </button>
            </div>
        </div>
    </div>

    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
