@php
    $readOnlyDnd = true;
    $secretaryCertificateFilename = 'Secretary Certificate Template.pdf';
    $steps = $dndSupportingData['steps'];
    $initialCompletedCount = $dndSupportingData['initialCompletedCount'];
    $initialCompletion = $dndSupportingData['initialCompletion'];
    $companies = $dndSupportingData['companies'];
    $distributors = $dndSupportingData['distributors'];
    $companyDocumentsByCompany = $dndSupportingData['companyDocumentsByCompany'];
    $initialFiles = $dndSupportingData['initialFiles'];
    $dealerApplicationId = $dndSupportingData['dealerApplicationId'];
    $formState = $dndSupportingData['formState'];
    $statusDates = $dndSupportingData['statusDates'];
    $todayDate = $dndSupportingData['todayDate'];
    $facilityClassificationOptions = $dndSupportingData['facilityClassificationOptions'];
    $facilityTypeOptions = $dndSupportingData['facilityTypeOptions'];
    $regionOptions = $dndSupportingData['regionOptions'];
    $projectTypeOptions = $dndSupportingData['projectTypeOptions'];
    $ocularInspectionCompleted = $dndSupportingData['ocularInspectionCompleted'];
    $architecturalApprovalOptions = $dndSupportingData['architecturalApprovalOptions'];
    $engineeringDisciplines = $dndSupportingData['engineeringDisciplines'];

    $alpineConfig = [
        'readOnlyDnd' => true,
        'isNewEntry' => false,
        'initialActiveId' => 'documents',
        'initialOpenSections' => ['documents' => true],
        'steps' => $steps,
        'companies' => $companies,
        'distributors' => $distributors,
        'companyDocumentsByCompany' => $companyDocumentsByCompany,
        'initialFiles' => $initialFiles,
        'dealerApplicationId' => $dealerApplicationId,
        'storeUrl' => '',
        'companyStoreUrl' => '',
        'cancelUrl' => route('bir.supporting-documents.index'),
        'initial' => $formState,
        'statusDates' => $statusDates,
        'todayDate' => $todayDate,
        'timezone' => config('compliance.sla.timezone', 'Asia/Manila'),
        'hasServerErrors' => false,
        'serverErrors' => [
            'company_name' => '',
            'dealer_name' => '',
            'proposed_location' => '',
            'facility_classification' => '',
            'facility_type' => '',
        ],
        'flashStatus' => null,
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <div class="flex min-w-0 items-center gap-3">
            <x-ui.back-button :href="route('bir.supporting-documents.index')" label="Supporting Documents" />
            <h1 class="gateway-topbar-title truncate">{{ $dealerName }}</h1>
            <x-ui.badge variant="info" size="sm">{{ $dealerApplication->reference_code }}</x-ui.badge>
        </div>
    </x-slot:topbar-header>

    <div
        class="dd-entry-page grid w-full min-w-0 gap-4"
        x-data="dealerDevelopmentEntry(@js($alpineConfig))"
    >
        <x-ui.sticky-stepper
            class="permit-stepper"
            heading="Supporting Documents"
            :show-percentage="true"
            :steps="$steps"
            :initial-completion="$initialCompletion"
            :initial-completed-count="$initialCompletedCount"
            initial-active-id="documents"
            aria-label="Supporting Documents sections"
        />

        <div class="dd-sections">
            {{-- Section 1: Dealer Information (Read-only DND Record) --}}
            <x-ui.panel
                id="section-dealer-information"
                data-dd-section="dealer-information"
                disclosure="dealer-information"
                :initially-open="false"
                class="dd-section-anchor dd-section-panel"
                x-bind:class="sectionPanelClasses('dealer-information')"
                title="Dealer Information"
                title-id="dealer-information-heading"
            >
                <x-slot:icon>
                    <x-icons.building-2 width="18" height="18" />
                </x-slot:icon>

                <x-slot:actions>
                    @include('dnd.dealer-development.partials.section-status', ['complete' => 'isDealerInfoComplete', 'started' => 'hasDealerInfoActivity'])
                </x-slot:actions>

                <div class="dd-form-grid">
                    <div class="ui-field ui-field-full">
                        <label for="bir_ro_company_name" class="ui-field-label">Company Name</label>
                        <x-ui.input
                            id="bir_ro_company_name"
                            type="text"
                            :value="$formState['company_name']"
                            disabled
                        />
                    </div>

                    <div class="ui-field">
                        <label for="bir_ro_dealer_name" class="ui-field-label">Proposed Dealer Name</label>
                        <x-ui.input
                            id="bir_ro_dealer_name"
                            type="text"
                            :value="$formState['dealer_name']"
                            disabled
                        />
                    </div>

                    <div class="ui-field">
                        <label for="bir_ro_proposed_location" class="ui-field-label">Proposed Location</label>
                        <x-ui.input
                            id="bir_ro_proposed_location"
                            type="text"
                            :value="$formState['proposed_location']"
                            disabled
                        />
                    </div>

                    <div class="ui-field">
                        <label for="bir_ro_facility_classification" class="ui-field-label">Facility Classification</label>
                        <x-ui.select id="bir_ro_facility_classification" disabled>
                            <option value="">Not recorded</option>
                            @foreach ($facilityClassificationOptions as $value => $label)
                                <option value="{{ $value }}" @selected($formState['facility_classification'] === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </x-ui.select>
                    </div>

                    <div class="ui-field">
                        <label for="bir_ro_facility_type" class="ui-field-label">Facility Type</label>
                        <x-ui.select id="bir_ro_facility_type" disabled>
                            <option value="">Not recorded</option>
                            @foreach ($facilityTypeOptions as $value => $label)
                                <option value="{{ $value }}" @selected($formState['facility_type'] === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </x-ui.select>
                    </div>
                </div>
            </x-ui.panel>

            {{-- Section 2: Documents (Read-only DND Record) --}}
            @include('dnd.dealer-development.partials.documents-section', [
                'readOnlyDnd' => true,
            ])

            {{-- Section 3: Lease Details (Read-only DND Record) --}}
            @include('dnd.dealer-development.partials.lease-details-section', [
                'readOnlyDnd' => true,
            ])

            {{-- Section 4: Project Plan (Read-only DND Record) --}}
            @include('dnd.dealer-development.partials.project-plan-section', [
                'readOnlyDnd' => true,
            ])
        </div>

        <x-ui.file-preview-dialog />
    </div>
</x-app-layout>
