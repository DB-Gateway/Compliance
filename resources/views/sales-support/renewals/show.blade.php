@php
    $sectionKeys = collect($sections)->map(fn ($section) => collect($section['items'])->pluck('key')->values());
    $statusVariant = match ($renewalOverview['status']) {
        'expired' => 'overdue',
        'expiring' => 'in-progress',
        default => 'resolved',
    };
    $overviewData = '{ get currentExpiry() { return saved.lto_accreditation?.renewal_overview ?? '.Illuminate\Support\Js::from($renewalOverview).' } }';
    $dealerClosed = config('compliance.features.dealer_operational_status') && ($accreditation->site?->isDealerClosed() ?? false);
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @if (session('success'))
        <x-ui.alert variant="success" dismissible>{{ session('success') }}</x-ui.alert>
    @endif

    <div class="pl-permit-page grid w-full max-w-none gap-4" x-data="salesSupportLtoApplication(@js($sectionKeys), @js((object) $saved->all()), true, @js($completedRenewal), @js($dealerClosed))"
        @click.window="guardExitLink($event)" @submit.window="guardExitForm($event)"
        @beforeunload.window="warnBeforeUnload($event)">
        @if (config('compliance.features.dealer_operational_status') && $accreditation->site?->isDealerClosed())
            <div class="ui-alert ui-alert-warning" role="status"><div class="ui-alert-content">Dealer closed. LTO work and requests are paused; existing records remain available.</div></div>
        @endif
        <header class="dr-overview pl-dealer-overview">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <h1>{{ $dealership['operating_name'] }}</h1>
                    <span class="dr-site-chip pl-dealer-reference">{{ $dealership['reference_code'] }}</span>
                    @if ($dealership['facility_classification'])
                        <span class="dr-site-chip">{{ $dealership['facility_classification'] }}</span>
                    @endif
                    <x-ui.badge :variant="$statusVariant" size="sm" dot
                        :x-data="$overviewData"
                        x-bind:class="{
                            'ui-badge-denied': currentExpiry.status === 'expired',
                            'ui-badge-in-progress': currentExpiry.status === 'expiring',
                            'ui-badge-resolved': currentExpiry.status === 'active'
                        }">
                        <span x-text="currentExpiry.label">{{ $renewalOverview['label'] }}</span>
                    </x-ui.badge>
                    @if ($accreditation->accreditation_number)
                        <span class="dr-site-chip">Accreditation # {{ $accreditation->accreditation_number }}</span>
                    @endif
                </div>
                <nav aria-label="LTO renewal navigation" class="ml-auto flex flex-wrap items-center justify-end gap-2">
                    @if ($completedRenewal && (! $dealerClosed || $historicalRenewal))
                        <x-ui.button :href="route('sales-support.renewals.show', ['accreditation' => $accreditation, 'cycle' => $nextRenewalCycle])"
                            variant="secondary" size="sm">{{ $historicalRenewal ? 'Current Renewal' : 'Start Next Renewal' }}</x-ui.button>
                    @endif
                    <x-ui.button :href="route('sales-support.renewals.index')" variant="secondary" size="sm">
                        <x-slot:icon><x-icons.arrow-left width="14" height="14" /></x-slot:icon>
                        Renewals
                    </x-ui.button>
                </nav>
            </div>
            @if ($dealership['address'])
                <p class="flex min-w-0 items-start gap-1.5">
                    <x-icons.map-pin width="14" height="14" class="mt-0.5 shrink-0" aria-hidden="true" />
                    <span>{{ $dealership['address'] }}</span>
                </p>
            @endif
        </header>

        @if ($renewalHistory->isNotEmpty())
            <nav aria-label="Previous renewals" class="flex flex-wrap items-center gap-2">
                @foreach ($renewalHistory as $previousCycle)
                    <x-ui.button :href="route('sales-support.renewals.show', ['accreditation' => $accreditation, 'cycle' => $previousCycle])"
                        variant="secondary" size="sm">View Renewal {{ $previousCycle }}</x-ui.button>
                @endforeach
            </nav>
        @endif

        @if ($permitEvidence !== [])
            <x-ui.panel title="Business Permit evidence for Renewal {{ $renewalCycle }}">
                <ul class="grid gap-2">
                    @foreach ($permitEvidence as $type => $file)
                        <li class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium">{{ $type === 'ctc' ? 'Business Permit CTC' : 'Business Permit Receipt' }}</span>
                            @if ($file['url'])
                                <x-ui.button :href="$file['url']" variant="secondary" size="sm">Download {{ $file['name'] }}</x-ui.button>
                            @else
                                <span class="ui-field-hint">{{ $file['name'] }} is unavailable.</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.panel>
        @endif

        @include('sales-support.applications.partials.feedback-toast', ['toastSource' => 'pageToast'])
        @if ($historicalRenewal)
            <x-ui.panel title="Renewal {{ $renewalCycle }} · Completed">
                <ul class="grid gap-3">
                    @foreach ($saved->except(['business_permit_ctc', 'business_permit_receipt']) as $key => $item)
                        @foreach ($item['files'] ?? [] as $file)
                            <li @class(['pl-rail-validity-row' => $key === \App\Models\LtoDraftItem::ACCREDITATION_KEY])>
                                <x-ui.button :href="$file['url']" variant="secondary" size="sm" class="justify-self-start">Download {{ $file['name'] }}</x-ui.button>
                                @if ($key === \App\Models\LtoDraftItem::ACCREDITATION_KEY)
                                    <span class="text-xs text-[var(--ui-ink)]" data-lto-accreditation-validity>
                                        <span class="font-semibold">Validity</span>
                                        @if ($item['validity']['date'] ?? null)
                                            <time datetime="{{ $item['validity']['date'] }}" class="tabular-nums">
                                                {{ \Illuminate\Support\Carbon::parse($item['validity']['date'])->format('M j, Y') }}
                                            </time>
                                        @else
                                            <span class="sr-only">No validity date</span><span aria-hidden="true">—</span>
                                        @endif
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </x-ui.panel>
        @else
        <div class="pl-permits-workspace pl-lto-workspace pl-resizable-workspace" data-panel-width-key="sales-support:{{ auth()->id() }}">
            <div class="pl-permits-main" id="lto-form-panel">
                @foreach ($sections as $id => $section)
                    @php($incompleteExpr = $id === 'business-permit' ? "status('{$id}') !== 'Completed'" : "status('{$id}') === 'In progress' || status('{$id}') === 'Pending'")
                    @php($usesDndDocumentStyle = $id === 'secretary-certificate')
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
                            @if ($completedRenewal)
                                <p class="ui-field-hint">{{ $permitEvidence === [] ? 'Archived permit evidence is unavailable for this renewal.' : 'See the permit evidence recorded for this renewal above.' }}</p>
                            @else
                                @include('sales-support.applications.partials.business-permit-panel')
                            @endif
                        @elseif ($id === 'unsold-units')
                            @include('sales-support.renewals.partials.unsold-units')
                        @else
                            <div @class(['dd-parts-stack', 'dd-company-document-list lto-document-panel' => $usesDndDocumentStyle])
                                :aria-busy="Boolean(savingPanels['{{ $id }}'])">
                                @foreach ($section['items'] as $item)
                                    @include('sales-support.applications.partials.draft-item', ['isRenewal' => true])
                                @endforeach
                                @if ($id !== 'renewal-form' && ! $completedRenewal && ! $dealerClosed)
                                    <div class="pl-permit-actions-row mt-4">
                                        <div class="pl-permit-actions-end">
                                            <x-ui.button type="button" variant="secondary" size="sm" x-cloak
                                                x-show="!panelEditing('{{ $id }}')" @click="beginPanelEdit('{{ $id }}')">
                                                <x-icons.pencil width="15" height="15" /> Edit
                                            </x-ui.button>
                                            <x-ui.button type="button" variant="primary" size="sm" x-cloak
                                                x-show="panelEditing('{{ $id }}')" @click="savePanel('{{ $id }}')"
                                                x-bind:disabled="Boolean(savingPanels['{{ $id }}']) || !panelDirty('{{ $id }}')">
                                                <x-icons.upload width="13" height="13" />
                                                <span x-text="savingPanels['{{ $id }}'] ? 'Saving…' : 'Save & Upload'">Save &amp; Upload</span>
                                            </x-ui.button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </x-ui.panel>
                @endforeach
                @include('sales-support.applications.partials.accreditation-panel', ['isRenewal' => true])
            </div>
            <x-ui.workspace-divider controls="lto-form-panel" label="Resize LTO renewal form and lifecycle panels" />
            @include('sales-support.applications.partials.lifecycle-rail', [
                'railTitle' => 'LTO renewal lifecycle',
                'progressLabel' => 'LTO renewal progress',
                'showAccreditationStep' => true,
                'accreditationStepLast' => true,
            ])
        </div>
        @endif
        @include('sales-support.applications.partials.secretary-preset-picker')
        <x-ui.dialog
            id="cancelEntryDialog"
            x-ref="cancelEntryDialog"
            title="Save changes before leaving?"
            description="You have unsaved changes to this renewal."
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
            <p class="ui-field-error dd-exit-error" role="alert" x-show="exitError" x-text="exitError" x-cloak></p>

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
