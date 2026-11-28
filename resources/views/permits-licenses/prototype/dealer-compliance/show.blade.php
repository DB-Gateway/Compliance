@php
    $steps = \App\Support\PermitsLicensesPrototype\PrototypeFixtures::PERMIT_STEPS;

    $requirementSections = [
        [
            'id' => 'bfp',
            'title' => 'BFP',
            'icon' => 'shield',
            'items' => [
                [
                    'key' => 'bfp_fsic',
                    'title' => 'BFP / FSIC (Fire Safety Inspection Certificate)',
                    'document' => 'BFP / FSIC',
                    'optionalizable' => false,
                ],
            ],
        ],
        [
            'id' => 'sanitary',
            'title' => 'Sanitary',
            'icon' => 'droplets',
            'items' => [
                [
                    'key' => 'sanitary_permit',
                    'title' => 'Sanitary Permit',
                    'document' => 'Sanitary Permit',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'building-inspection',
            'title' => 'Building Inspection',
            'icon' => 'building-2',
            'items' => [
                [
                    'key' => 'building_inspection',
                    'title' => 'Building Inspection Certificate',
                    'document' => 'Building Inspection Certificate',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'dti',
            'title' => 'DTI',
            'icon' => 'clipboard-check',
            'items' => [
                [
                    'key' => 'dti_permit',
                    'title' => 'DTI Permit & Accreditation Rating',
                    'document' => 'DTI Permit',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'insurance',
            'title' => 'Insurance',
            'icon' => 'shield',
            'items' => [
                [
                    'key' => 'cgli',
                    'title' => 'Comprehensive General Liability Insurance (CGLI)',
                    'document' => 'CGLI Policy',
                    'optionalizable' => true,
                ],
                [
                    'key' => 'performance_bond',
                    'title' => 'Performance Bond',
                    'document' => 'Performance Bond',
                    'optionalizable' => true,
                ],
            ],
        ],
        [
            'id' => 'bir',
            'title' => 'BIR',
            'icon' => 'landmark',
            'items' => [
                [
                    'key' => 'bir_ocn',
                    'title' => 'BIR OCN / COR',
                    'document' => 'BIR Certificate of Registration',
                    'optionalizable' => true,
                ],
                ['key' => 'bir_tin', 'title' => 'Branch TIN No.', 'optionalizable' => true],
            ],
        ],
        [
            'id' => 'denr',
            'title' => 'DENR',
            'icon' => 'compass',
            'items' => [
                [
                    'key' => 'dealer_denr',
                    'title' => 'Dealer DENR Certificate',
                    'document' => 'Dealer DENR Certificate',
                    'optionalizable' => true,
                    'icon' => 'award',
                ],
                [
                    'key' => 'pco_denr_coa',
                    'title' => 'PCO DENR Certificate of Accreditation (COA)',
                    'document' => 'PCO DENR COA',
                    'optionalizable' => true,
                    'icon' => 'award',
                ],
                [
                    'key' => 'dealer_denr_hwgr',
                    'title' => 'Dealer DENR Hazardous Waste Generator Registration (HWGR)',
                    'document' => 'DENR HWGR Certificate',
                    'optionalizable' => true,
                ],
            ],
        ],
    ];

    $protoConfig = [
        'dataset' => $prototypeData,
        'dealerKey' => $dealerKey,
        'fallbackDealer' => $dealer,
        'initialTab' => $initialTab,
        'steps' => $steps,
        'routes' => [
            'dashboard' => route('permits-licenses.dashboard'),
            'companyIndex' => route('permits-licenses.company-documents.index'),
            'companyShowBase' => url('/permits-licenses/company-documents'),
            'dealerIndex' => route('permits-licenses.dealer-compliance.index'),
            'dealerShowBase' => url('/permits-licenses/dealer-compliance'),
            'renewalIndex' => route('permits-licenses.renewals.index'),
            'renewalShowBase' => url('/permits-licenses/renewals'),
        ],
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $dealer['dealer_name'] }}</h1>
    </x-slot:topbar-header>

    <div
        class="pl-permit-page"
        x-data="plDealerComplianceShow(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        <x-ui.sticky-stepper
            class="permit-stepper"
            heading="Business Permit Requirements"
            :show-percentage="true"
            :steps="$steps"
            :initial-completion="0"
            :initial-completed-count="0"
            initial-active-id="prerequisites"
            aria-label="Business Permit compliance sections"
        >
            <x-slot:action>
                <x-ui.button type="button" size="sm" @click="saveAndContinue()" x-bind:disabled="!changedSectionKeys.length" disabled>
                    <x-slot:icon><x-icons.save width="16" height="16" /></x-slot:icon>
                    <span x-text="nextStep ? 'Save and Continue' : 'Save changes'">Save and Continue</span>
                </x-ui.button>
            </x-slot:action>
        </x-ui.sticky-stepper>

        <div class="dd-sections">
            {{-- Dealership Business Permit Header Panel --}}
            <x-ui.panel
                :title="$dealer['dealer_name']"
                :subtitle="'Business Permit Compliance · '.$dealer['company_name'].' · '.$dealer['reference_id']"
            >
                <x-slot:icon><x-icons.building-2 width="18" height="18" /></x-slot:icon>
            </x-ui.panel>

            {{-- Section 1: Prerequisites (DND Source Documents) --}}
            <x-ui.panel
                id="section-prerequisites"
                data-dd-section="prerequisites"
                @focusin="activeStepId = 'prerequisites'"
                @click="activeStepId = 'prerequisites'"
                disclosure="prerequisites"
                class="dd-section-anchor dd-section-panel"
                x-bind:class="sectionPanelClasses('prerequisites')"
                title="Prerequisites"
                title-id="prerequisites-heading"
            >
                <x-slot:icon>
                    <x-icons.file-text width="18" height="18" />
                </x-slot:icon>

                <x-slot:actions>
                    <span x-show="getStepStatus('prerequisites') === 'completed'" x-cloak>
                        <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
                    </span>
                    <span x-show="getStepStatus('prerequisites') === 'incomplete'" x-cloak>
                        <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
                    </span>
                </x-slot:actions>

                <div class="dd-repo-list" role="list" aria-label="DND prerequisite documents">
                    <template x-for="doc in (dealer.dnd_documents || [])" :key="`prereq-${doc.key}`">
                        <div class="dd-repo-row" role="listitem">
                            <div class="dd-repo-row-main">
                                <span
                                    class="dd-repo-check"
                                    :class="doc.status !== 'Available' ? 'bg-[var(--ui-surface-subtle)] text-[var(--ui-ink-subtle)]' : ''"
                                    aria-hidden="true"
                                >
                                    <template x-if="doc.status === 'Available'">
                                        <x-icons.circle-check width="15" height="15" />
                                    </template>
                                    <template x-if="doc.status !== 'Available'">
                                        <x-icons.clock width="15" height="15" />
                                    </template>
                                </span>
                                <div style="min-width: 0;">
                                    <span class="dd-repo-title" x-text="doc.label"></span>
                                    <span
                                        class="dd-repo-sub"
                                        x-text="doc.status === 'Available'
                                            ? `Maintained by DND · ${doc.file_name || 'On file'}${doc.uploaded_at ? ` · Uploaded ${doc.uploaded_at}` : ''}`
                                            : 'Maintained by DND · Waiting for upload'"
                                    ></span>
                                </div>
                            </div>

                            <div class="dd-repo-row-actions">
                                <span
                                    class="ui-badge ui-badge-sm"
                                    :class="doc.status === 'Available' ? 'ui-badge-resolved' : 'ui-badge-pending'"
                                    x-text="doc.status === 'Available' ? 'On File' : 'Pending'"
                                ></span>
                                <template x-if="doc.status === 'Available'">
                                    <button
                                        type="button"
                                        class="dd-view-pdf-btn"
                                        @click="previewDndDoc(doc)"
                                    >
                                        <x-icons.download width="13" height="13" />
                                        <span>View PDF</span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </x-ui.panel>

            {{-- Sections 2 to 8: BFP, Sanitary, Building Inspection, DTI, Insurance, BIR, DENR --}}
            @foreach ($requirementSections as $section)
                @php
                    $multipleItems = count($section['items']) > 1;
                @endphp
                <x-ui.panel
                    id="section-{{ $section['id'] }}"
                    data-dd-section="{{ $section['id'] }}"
                    @focusin="activeStepId = '{{ $section['id'] }}'"
                    @click="activeStepId = '{{ $section['id'] }}'"
                    :disclosure="$section['id']"
                    class="dd-section-anchor dd-section-panel"
                    x-bind:class="sectionPanelClasses('{{ $section['id'] }}')"
                    :title="$multipleItems ? $section['title'] : $section['items'][0]['title']"
                    title-id="{{ $section['id'] }}-heading"
                >
                    <x-slot:icon>
                        @include('components.icons.'.$section['icon'], ['attributes' => new \Illuminate\View\ComponentAttributeBag(['width' => 18, 'height' => 18])])
                    </x-slot:icon>

                    <x-slot:actions>
                        <div class="grid gap-2">
                            @foreach ($section['items'] as $item)
                                @php
                                    $reqKey = $item['key'];
                                @endphp
                                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ $item['title'] }}">
                                    @if ($multipleItems)
                                        <span id="part-{{ $reqKey }}-heading" class="pl-permit-item-label">{{ $item['title'] }}</span>
                                    @endif
                                    @if ($item['optionalizable'])
                                        <span
                                            class="ui-badge ui-badge-sm"
                                            :class="isBpOptional('{{ $reqKey }}') ? 'ui-badge-neutral' : 'ui-badge-info'"
                                            x-text="isBpOptional('{{ $reqKey }}') ? 'Optional' : 'Required'"
                                        ></span>
                                        <x-ui.button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            @click="toggleBpOptional('{{ $reqKey }}')"
                                        >
                                            <span x-text="isBpOptional('{{ $reqKey }}') ? 'Set Required' : 'Mark Optional'"></span>
                                        </x-ui.button>
                                    @else
                                        <span class="ui-badge ui-badge-denied ui-badge-sm">Mandatory for BP</span>
                                    @endif

                                    <span
                                        class="ui-badge ui-badge-sm"
                                        :class="dealer.requirements?.['{{ $reqKey }}']?.status === 'Completed' ? 'ui-badge-resolved' : 'ui-badge-pending'"
                                        x-text="dealer.requirements?.['{{ $reqKey }}']?.status || 'Pending'"
                                    ></span>
                                </div>
                            @endforeach
                        </div>
                    </x-slot:actions>

                    <div class="dd-parts-stack">
                        @foreach ($section['items'] as $item)
                            @php
                                $reqKey = $item['key'];
                                $requirement = $prototypeData['requirement_catalog'][$reqKey];
                                $numberId = 'permit-number-'.$reqKey;
                                $validityId = 'permit-validity-'.$reqKey;
                                $fileId = 'permit-document-'.$reqKey;
                            @endphp
                            <section class="dd-part" aria-labelledby="{{ $multipleItems ? 'part-'.$reqKey : $section['id'] }}-heading">
                                <template x-if="inlineRequirements['{{ $reqKey }}']">
                                    <form
                                        class="grid gap-4"
                                        x-data="{ get draft() { return inlineRequirements['{{ $reqKey }}']; } }"
                                        @submit.prevent="saveAndContinue()"
                                    >
                                        <div class="dd-form-grid">
                                            <div class="ui-field">
                                                <label for="{{ $numberId }}" class="ui-field-label">
                                                    {{ $requirement['number_label'] ?? 'Reference / Permit Number' }}
                                                </label>
                                                <x-ui.input
                                                    :id="$numberId"
                                                    maxlength="120"
                                                    x-model="draft.number"
                                                    x-bind:aria-invalid="Boolean(draft.errors.number)"
                                                    aria-describedby="{{ $numberId }}-error"
                                                    @input="delete draft.errors.number"
                                                />
                                                <p id="{{ $numberId }}-error" class="ui-field-error" role="alert" x-show="draft.errors.number" x-text="draft.errors.number" x-cloak></p>
                                            </div>

                                            @if ($requirement['has_expiry'])
                                                <div class="ui-field" x-data="{ get validity() { return validityFor('{{ $reqKey }}', draft.validityDate); } }">
                                                    <div class="dd-field-label-row">
                                                        <label for="{{ $validityId }}" class="ui-field-label">Validity / Expiry Date</label>
                                                        <span
                                                            class="ui-badge ui-badge-sm pl-proto-num"
                                                            :class="{
                                                                'ui-badge-denied': validity.badgeVariant === 'danger',
                                                                'ui-badge-in-progress': validity.badgeVariant === 'in-progress',
                                                                'ui-badge-resolved': validity.badgeVariant === 'resolved',
                                                                'ui-badge-neutral': validity.badgeVariant === 'neutral',
                                                            }"
                                                            x-show="validity.code !== 'not_recorded'"
                                                            x-text="validity.label"
                                                            x-cloak
                                                        ></span>
                                                    </div>
                                                    <x-ui.input
                                                        :id="$validityId"
                                                        type="date"
                                                        x-model="draft.validityDate"
                                                        x-bind:aria-invalid="Boolean(draft.errors.validityDate)"
                                                        aria-describedby="{{ $validityId }}-error"
                                                        @input="delete draft.errors.validityDate"
                                                    />
                                                    <p id="{{ $validityId }}-error" class="ui-field-error" role="alert" x-show="draft.errors.validityDate" x-text="draft.errors.validityDate" x-cloak></p>
                                                </div>
                                            @else
                                                <div class="ui-field">
                                                    <span class="ui-field-label">Validity</span>
                                                    <div class="ui-readonly">No expiry</div>
                                                </div>
                                            @endif

                                            @isset($item['document'])
                                                <x-ui.file-dropzone
                                                    class="permit-document-upload"
                                                    :id="$fileId"
                                                    :title="'Upload '.$item['document']"
                                                    model="draft.fileName"
                                                    accept=".pdf,.jpg,.jpeg,.png"
                                                    formats="PDF, JPG, PNG up to 10 MB"
                                                    :compact="true"
                                                    :on-preview="'previewSupportingDocument('.\Illuminate\Support\Js::from($reqKey).')'"
                                                    file-error="draft.errors.file"
                                                    on-change="handleReqFile($event, draft)"
                                                    :on-remove="'clearReqFile('.\Illuminate\Support\Js::from($fileId).', draft)'"
                                                >
                                                    <x-slot:icon>
                                                        <x-dynamic-component :component="'icons.'.($item['icon'] ?? $section['icon'])" width="20" height="20" />
                                                    </x-slot:icon>
                                                </x-ui.file-dropzone>
                                            @endisset
                                        </div>

                                        <p class="ui-field-error" role="alert" x-show="draft.generalError" x-text="draft.generalError" x-cloak></p>
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <x-ui.button type="button" variant="secondary" size="sm" @click="openRequirementForm('{{ $reqKey }}')">
                                                Requirement details
                                            </x-ui.button>
                                        </div>
                                    </form>
                                </template>
                            </section>
                        @endforeach
                    </div>
                </x-ui.panel>
            @endforeach
        </div>

        @include('permits-licenses.prototype.dealer-compliance.partials.requirement-dialogs')

        <x-ui.dialog
            id="plSupportingDocumentPreviewDialog"
            size="xl"
            variant="info"
            class="dd-file-preview-dialog"
            aria-labelledby="plSupportingDocumentPreviewTitle"
            @close="clearSupportingDocumentPreview()"
        >
            <x-slot:icon><x-icons.eye width="19" height="19" /></x-slot:icon>
            <x-slot:header>
                <h2
                    id="plSupportingDocumentPreviewTitle"
                    class="ui-dialog-title dd-preview-header-filename"
                    x-text="supportingDocumentPreview?.name"
                >Supporting document preview</h2>
            </x-slot:header>

            <div class="dd-file-preview-stage">
                <template x-if="supportingDocumentPreview?.isPdf">
                    <iframe
                        :src="supportingDocumentPreview.url"
                        :title="supportingDocumentPreview.name"
                        class="dd-file-preview-frame"
                    ></iframe>
                </template>

                <template x-if="supportingDocumentPreview && !supportingDocumentPreview.isPdf">
                    <div class="dd-file-preview-image-wrap">
                        <img
                            :src="supportingDocumentPreview.url"
                            :alt="supportingDocumentPreview.name"
                            class="dd-file-preview-image"
                        >
                    </div>
                </template>
            </div>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    </div>
</x-app-layout>
