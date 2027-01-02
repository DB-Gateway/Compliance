@php
    $sectionKeys = collect($sections)->map(fn ($section) => collect($section['items'])->pluck('key')->values());
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <div class="pl-permit-page grid w-full max-w-none gap-4" x-data="salesSupportLtoApplication(@js($sectionKeys), @js((object) $saved->all()), false, false, @js($dealerClosed ?? false))"
        @click.window="guardExitLink($event)" @submit.window="guardExitForm($event)"
        @beforeunload.window="warnBeforeUnload($event)">
        @if ($dealerClosed ?? false)
            <x-ui.alert variant="warning" role="status">Dealer closed. LTO work and requests are paused; existing records remain available.</x-ui.alert>
        @endif
        <x-ui.dealer-overview
            :title="$dealership['operating_name']"
            :reference="$dealership['reference_code']"
            :classification="$dealership['facility_classification']"
            :company="$dealership['legal_name']"
            :location="$dealership['address']"
        />

        <x-ui.feedback-toast />
        <x-ui.resizable-workspace
            class="pl-lto-workspace"
            :storage-key="'sales-support:'.auth()->id()"
            main-id="lto-form-panel"
            divider-label="Resize LTO application form and lifecycle panels"
        >
                @foreach ($sections as $id => $section)
                    @php($incompleteExpr = $id === 'business-permit' ? "status('{$id}') !== 'Completed'" : "status('{$id}') === 'In progress' || status('{$id}') === 'Pending'")
                    @php($usesDndDocumentStyle = in_array($id, ['documents-ids', 'photos'], true))
                    <x-ui.panel variant="dossier" id="section-{{ $id }}" class="dd-section-anchor dd-section-panel" x-bind:class="{
                            'is-selected': activeSection === '{{ $id }}',
                            'is-completed-section': status('{{ $id }}') === 'Completed',
                            'is-incomplete-section': {{ $incompleteExpr }}
                        }"
                        @pointerdown.capture="activateSection('{{ $id }}')"
                        @focusin="activateSection('{{ $id }}')"
                        :title="$section['title']" title-id="{{ $id }}-heading" tabindex="-1">
                        <x-slot:icon>
                            <x-dynamic-component :component="'icons.'.$section['icon']" width="18" height="18" />
                        </x-slot:icon>
                        <x-slot:actions>
                            <div class="pl-permit-panel-badges">
                                <span class="ui-badge ui-badge-sm" :class="{
                                    'ui-badge-resolved': status('{{ $id }}') === 'Completed',
                                    'ui-badge-in-progress': status('{{ $id }}') === 'In progress' || status('{{ $id }}') === 'Pending',
                                    'ui-badge-pending': status('{{ $id }}') === 'Not started'
                                }">
                                    <span class="ui-badge-dot" aria-hidden="true"></span>
                                    <span x-text="status('{{ $id }}')"></span>
                                </span>
                            </div>
                        </x-slot:actions>

                        @if ($id === 'business-permit')
                            @include('sales-support.applications.partials.business-permit-panel')
                        @else
                            <div @class(['dd-parts-stack', 'dd-company-document-list lto-document-panel' => $usesDndDocumentStyle])
                                :aria-busy="Boolean(savingPanels['{{ $id }}'])">
                                @foreach ($section['items'] as $item)
                                    @include('sales-support.applications.partials.draft-item')
                                @endforeach
                                @if ($id !== 'application-form' && ! ($dealerClosed ?? false))
                                    <div class="pl-permit-actions-row ui-sticky-section-actions mt-4">
                                        <div class="pl-permit-actions-end">
                                            <x-ui.button type="button" variant="secondary" size="md" x-cloak
                                                x-show="!panelEditing('{{ $id }}')" @click="beginPanelEdit('{{ $id }}')">
                                                <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                                                Edit
                                            </x-ui.button>
                                            <x-ui.button type="button" variant="secondary" size="sm" x-cloak
                                                x-show="panelEditing('{{ $id }}')" @click="cancelPanelEdit('{{ $id }}')"
                                                x-bind:disabled="Boolean(savingPanels['{{ $id }}'])">
                                                Cancel
                                            </x-ui.button>
                                            <x-ui.button type="button" variant="primary" size="sm" x-cloak
                                                x-show="panelEditing('{{ $id }}')" @click="savePanel('{{ $id }}')"
                                                x-bind:disabled="Boolean(savingPanels['{{ $id }}']) || !panelDirty('{{ $id }}')">
                                                <span x-text="savingPanels['{{ $id }}'] ? 'Saving…' : @js($id === 'mairdoe' ? 'Save' : 'Save & Upload')">{{ $id === 'mairdoe' ? 'Save' : 'Save & Upload' }}</span>
                                            </x-ui.button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </x-ui.panel>
                @endforeach
                @include('sales-support.applications.partials.accreditation-panel')
            <x-slot:rail>
                @include('sales-support.applications.partials.lifecycle-rail', ['showAccreditationStep' => true])
            </x-slot:rail>
        </x-ui.resizable-workspace>
        @include('sales-support.applications.partials.secretary-preset-picker')
        @include('sales-support.applications.partials.remove-document-dialog')
        <x-ui.dialog
            id="cancelEntryDialog"
            x-ref="cancelEntryDialog"
            title="Save changes before leaving?"
            description="You have unsaved changes to this application."
            size="sm"
            variant="danger"
            :dismissible="false"
            @cancel.prevent="cancelPageExit()"
        >
            <x-slot:icon>
                <x-icons.triangle-alert width="19" height="19" />
            </x-slot:icon>
            <x-slot:close>
                <button type="button" class="ui-dialog-close dd-exit-close" aria-label="Close and keep editing" autofocus
                    x-bind:disabled="savingBeforeExit" @click="cancelPageExit()">
                    <x-icons.x width="24" height="24" aria-hidden="true" />
                </button>
            </x-slot:close>
            <x-ui.field-error class="dd-exit-error" x-show="exitError" x-text="exitError" x-cloak />

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary"
                    x-bind:disabled="savingBeforeExit || isSubmitting" @click="confirmPageExit(false)">Discard Changes</x-ui.button>
                <x-ui.button type="button"
                    x-bind:disabled="savingBeforeExit" @click="confirmPageExit(true)">
                    <span x-text="savingBeforeExit ? 'Saving…' : 'Save Changes'">Save Changes</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    </div>
    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
