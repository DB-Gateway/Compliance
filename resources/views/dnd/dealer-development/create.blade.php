@php
    $leaseDirectoryView = $leaseDirectoryView ?? false;
    $dealerDevelopmentIndexRoute = route('dnd.dealer-development.index');
    $requestedSection = request()->query('section');
    $initialActiveId = $dealerApplicationId !== null && in_array($requestedSection, ['documents', 'corporate-documents'], true)
        ? 'documents' : 'dealer-information';
    $readOnlyDnd = false;
    $dealerStatusEnabled = config('compliance.features.dealer_operational_status');
    $dealerClosed = $dealerStatusEnabled && $dealerOperationalStatus === 'closed';
    $completedView = $completedView ?? false;
    $canChangeDealerStatus = $dealerStatusEnabled && $dealerApplicationId && ! $completedView;
    $sectionPanelVariant = 'dossier';
    $isSystemAdministrator = auth()->user()->isSystemAdministrator();
    $canRemoveFacilityOptions = ! $completedView;
    $stepsById = array_column($steps, null, 'id');
    $lifecycleSteps = [];
    foreach (\App\Models\DealerApplication::LIFECYCLE_SECTIONS as $id => $label) {
        $step = $stepsById[$id] ?? ['id' => $id, 'anchor' => 'section-'.$id];
        $lifecycleSteps[] = array_replace($step, ['label' => $label]);
    }
    $alpineConfig = [
        'maxFileUploads' => (int) ini_get('max_file_uploads'),
        'isNewEntry' => $isNewEntry,
        'leaseDirectoryView' => $leaseDirectoryView,
        'leaseOverview' => $leaseDirectoryView ? \Illuminate\Support\Arr::only($leaseDirectoryRow, ['validity', 'range', 'term_type']) : null,
        'recordIsCompleted' => ($formState['status'] ?? 'incomplete') === 'completed' && $dealerApplicationId !== null,
        'dealerActivity' => $dealerActivity ?? [],
        'readOnlyDnd' => $completedView,
        'dealerClosed' => $dealerClosed,
        'isCompletedEntry' => ! $leaseDirectoryView && ($formState['status'] ?? 'incomplete') === 'completed' && $dealerApplicationId !== null,
        'completedUrl' => $dealerApplicationId ? route('dnd.dealer-development.completed', $dealerApplicationId) : null,
        'initialActiveId' => $initialActiveId,
        'steps' => $lifecycleSteps,
        'savedCompleteSections' => $savedCompleteSections,
        'savedFacilityHub' => $savedFacilityHub,
        'companies' => $companies,
        'cityPresets' => $cityPresets ?? \App\Support\PhilippineLocationPresets::directoryOptions(),
        'cityPresetStoreUrl' => route('dnd.dealer-development.city-presets.store'),
        'cityPresetUpdateUrl' => route('dnd.dealer-development.city-presets.update', ['locationPreset' => '__preset__']),
        'cityPresetDeleteUrl' => ! $completedView ? route('dnd.dealer-development.city-presets.destroy') : null,
        'selectedInactiveCompany' => $selectedInactiveCompany ?? null,
        'distributors' => $distributors,
        'companyDocumentsByCompany' => $companyDocumentsByCompany ?? [],
        'companyDocumentsEndpoint' => $companyDocumentsEndpoint ?? null,
        'pendingLeaseRenewal' => $pendingLeaseRenewal ?? false,
        'currentSignedTerm' => $currentSignedTerm ?? null,
        'initialFiles' => $initialFiles ?? [],
        'eligibleLeasesUrl' => $dealerApplicationId ? route('dnd.dealer-development.leases.eligible', $dealerApplicationId) : null,
        'dealerReference' => $dealerReference,
        'dealerApplicationId' => $dealerApplicationId ?? null,
        'editUrl' => $dealerApplicationId ? route('dnd.dealer-development.edit', $dealerApplicationId) : null,
        'additionalDocumentRemovalUrl' => ! $completedView && $dealerApplicationId
            ? route('dnd.dealer-development.additional-documents.destroy', $dealerApplicationId) : null,
        'sectionRevisions' => $sectionRevisions,
        'storeUrl' => $storeUrl ?? route('dnd.dealer-development.store'),
        'completionUrl' => $dealerApplicationId ? route('dnd.dealer-development.complete', $dealerApplicationId) : null,
        'readyToComplete' => $dealerApplicationId && $initialCompletedCount === count($steps) && $formState['status'] !== 'completed' && !$errors->any(),
        'companyStoreUrl' => route('dnd.dealer-development.companies.store'),
        'companyRemoveUrl' => ! $completedView ? route('dnd.dealer-development.companies.remove') : null,
        'companyUpdateUrl' => ! $completedView
            ? route('dnd.dealer-development.companies.update', ['company' => '__company__']) : null,
        'facilityOptionStoreUrl' => route('dnd.dealer-development.facility-options.store'),
        'facilityOptionUpdateUrl' => route('dnd.dealer-development.facility-options.update'),
        'facilityOptionDeleteUrl' => $canRemoveFacilityOptions ? route('dnd.dealer-development.facility-options.destroy') : null,
        'canRemoveFacilityOptions' => $canRemoveFacilityOptions,
        'customFacilityOptions' => array_map(fn (array $usage) => $usage['custom'], $facilityOptionUsage),
        'facilityOptionsInUse' => array_map(fn (array $usage) => $usage['inUse'], $facilityOptionUsage),
        'defaultFacilityOptions' => [
            'facility_classification' => array_diff_key($facilityClassificationOptions, array_flip($facilityOptionUsage['facility_classification']['custom'])),
            'facility_type' => array_diff_key($facilityTypeOptions, array_flip($facilityOptionUsage['facility_type']['custom'])),
            'facility_hub' => array_diff_key(array_combine($facilityHubOptions, $facilityHubOptions), array_flip($facilityOptionUsage['facility_hub']['custom'])),
        ],
        'cancelUrl' => $dealerDevelopmentIndexRoute,
        'initial' => $formState,
        'statusDates' => $statusDates,
        'todayDate' => $todayDate,
        'timezone' => config('compliance.sla.timezone', 'Asia/Manila'),
        'hasServerErrors' => $errors->any(),
        'serverErrors' => [
            'company_name' => $errors->first('company_name'),
            'dealer_name' => $errors->first('dealer_name'),
            'facility_classification' => $errors->first('facility_classification'),
            'facility_type' => $errors->first('facility_type'),
            'facility_hub' => $errors->first('facility_hub'),
            'remarks' => $errors->first('remarks'),
        ],
        'flashStatus' => session('dealer_operational_status_feedback')
            ?? ($isSystemAdministrator ? null : session('dealer_development_status')),
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    @if (! app(\Illuminate\Foundation\Vite::class)->isRunningHot())
        @push('head')
            <link rel="modulepreload" href="{{ \Illuminate\Support\Facades\Vite::asset('resources/js/ui/dealer-development-entry.js') }}">
        @endpush
    @endif
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title dd-entry-title">{{ $leaseDirectoryView ? 'Lease Directory' : 'Dealer Development' }}</h1>
    </x-slot:topbar-header>

    <div
        class="dd-entry-page dd-dealer-form pl-permit-page grid w-full max-w-none gap-4 {{ $completedView ? 'dd-completed-form-view' : '' }}"
        x-data="dealerDevelopmentEntry(@js($alpineConfig))"
        @click.window="guardExitLink($event)"
        @submit.window="guardExitForm($event)"
        @beforeunload.window="warnBeforeUnload($event)"
        @focusin="activeStepId = $event.target.closest('[data-dd-section]')?.dataset.ddSection || activeStepId"
        @click="activeStepId = $event.target.closest('[data-dd-section]')?.dataset.ddSection || activeStepId"
    >
        <x-ui.dealer-overview
            heading-tag="h2"
            x-ref="stickyStepperWrap"
            :title="$leaseDirectoryView ? ($formState['lease']['site_address'] ?: 'Site address not recorded') : null"
            :company="! $leaseDirectoryView && filled($formState['company_name']) ? $formState['company_name'] : null"
            :location="($completedView || filled($formState['company_name']) || filled($formState['lease']['site_address'] ?? null) || ($leaseDirectoryView && filled($formState['lease']['region'] ?? null))) && ($leaseDirectoryView || filled($formState['lease']['site_address'] ?? null)) ? ($leaseDirectoryView ? ($formState['lease']['region'] ?: 'Region not recorded') : $formState['lease']['site_address']) : null"
        >
            @unless ($leaseDirectoryView)
                <x-slot:leading>
                    <h2 class="pl-overview-title" x-text="dealerName.trim() || 'Create Dealer'">{{ trim($formState['dealer_name']) ?: 'Create Dealer' }}</h2>
                </x-slot:leading>
                <x-slot:chips>
                    <span class="dr-site-chip pl-dealer-reference" x-show="dealerReference" x-text="dealerReference"
                        @if (!$dealerReference) x-cloak @endif>{{ $dealerReference }}</span>
                    @if ($dealerStatusEnabled && $dealerApplicationId)
                        <span @class(['dr-site-chip dd-dealer-status-chip', 'is-closed' => $dealerClosed])>
                            @if ($dealerClosed)
                                <x-icons.lock-keyhole width="14" height="14" aria-hidden="true" />
                                Closed
                            @else
                                <x-icons.circle-check width="14" height="14" aria-hidden="true" />
                                Active
                            @endif
                        </span>
                    @endif
                    <span class="dr-site-chip" aria-label="Facility Ownership"
                        x-text="propertyTenure === 'owned' ? 'Owned' : 'Lease'">{{ ($formState['property_tenure'] ?? 'leased') === 'owned' ? 'Owned' : 'Lease' }}</span>
                </x-slot:chips>
                <x-slot:actions>
                    <div class="ml-auto flex items-center gap-2">
                        @if ($completedView)
                            <x-ui.button :href="route('dnd.dealer-development.edit', $dealerApplicationId)" variant="secondary" size="md" class="dd-completed-edit-button">
                                <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                                Edit
                            </x-ui.button>
                        @else
                        <span class="text-xs text-[var(--ui-ink-muted)]" role="status" x-cloak
                            x-text="isSubmitting ? 'Saving changes…' : (savedAt && !isDirty ? 'Saved' : '')"></span>
                        @endif
                        <x-ui.button type="button" size="sm" x-cloak
                            x-show="canCompleteSavedEntry" x-bind:disabled="isSubmitting"
                            aria-haspopup="dialog" @click="openCompletionDialog()">Complete Dealer</x-ui.button>
                    </div>
                </x-slot:actions>
            @endunless
            @unless ($completedView || filled($formState['company_name']) || filled($formState['lease']['site_address'] ?? null) || ($leaseDirectoryView && filled($formState['lease']['region'] ?? null)))
                <p class="flex min-w-0 items-start gap-1.5">
                    <x-icons.briefcase width="14" height="14" class="mt-0.5 shrink-0" aria-hidden="true" />
                    <span>Track this dealer from proposal to turnover.</span>
                </p>
            @endunless
            <x-ui.validation-banner id="dealer-identity-alert" hidden x-ref="dealerIdentityAlert" x-bind:hidden="!dealerIdentityAlertMessage" tabindex="-1">
                <span x-text="dealerIdentityAlertMessage"></span>
            </x-ui.validation-banner>
            <x-ui.validation-banner hidden x-ref="saveConflictBanner" x-bind:hidden="!saveConflict" tabindex="-1">
                <span x-text="saveConflict"></span>
                <a class="underline" x-bind:href="editUrl" target="_blank" rel="noopener">Open latest entry in a new tab</a>
            </x-ui.validation-banner>
        </x-ui.dealer-overview>

        @if (session('dealer_development_status'))
            <x-ui.alert variant="success" :dismissible="true" class="mb-4">
                {{ session('dealer_development_status') }}
            </x-ui.alert>
        @endif

        <x-ui.resizable-workspace
            storage-key="dnd:{{ auth()->id() }}"
            main-id="dealer-development-form-panel"
            divider-label="Resize Dealer Development form and lifecycle panels"
        >
            @unless ($leaseDirectoryView)
            <form
                method="POST"
                action="{{ $storeUrl ?? route('dnd.dealer-development.store') }}"
                novalidate
                @submit.prevent
            >
                @csrf
                <input type="hidden" name="company_id" :value="companyId" value="{{ $formState['company_id'] }}">
                <input type="hidden" name="company_name" :value="companyName" value="{{ $formState['company_name'] }}">

                <x-ui.panel
                    variant="dossier"
                    id="section-dealer-information"
                    data-dd-section="dealer-information"
                    @focusin.capture="activateUnfinishedSection('dealer-information', $event)" @pointerdown.capture="activateUnfinishedSection('dealer-information', $event)"
                    x-data="{ get sectionLocked() { return this.isSectionLocked('dealer-information') } }"
                    class="dd-section-anchor dd-section-panel"
                    x-bind:class="sectionPanelClasses('dealer-information')"
                    title="Dealer Information"
                    title-id="dealer-information-heading"
                >
                    <x-slot:icon>
                        <x-icons.building-2 width="18" height="18" />
                    </x-slot:icon>

                    <x-slot:actions>
                        <div class="pl-permit-panel-badges">
                            @include('dnd.dealer-development.partials.section-status', ['complete' => 'isDealerInfoComplete', 'started' => 'hasDealerInfoActivity'])
                        </div>
                    </x-slot:actions>

                    @if ($dealerClosed)
                        <div class="ui-alert ui-alert-warning" role="status"><div class="ui-alert-content">Dealer closed. DND, Permits, and LTO work and requests are paused. Lease management remains available.</div></div>
                    @endif

                    <x-ui.validation-banner
                        class="mt-0 mb-4"
                        x-show="validationSummary !== ''"
                        :x-cloak="! $errors->any()"
                    >
                        <span x-text="validationSummary">{{ $errors->any() ? 'Please complete the required fields in Dealer Information before continuing.' : '' }}</span>
                    </x-ui.validation-banner>

                    <div class="dd-form-grid pl-permit-grid-2 dd-dealer-company-grid">
                        <div @class(['dd-field-label-row items-center', 'ui-field-full' => ! $dealerStatusEnabled])>
                            <label for="company_name_search" class="ui-field-label">
                                <span>Company Name</span>
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </label>
                            @unless ($completedView)
                                <div class="flex shrink-0 items-center" x-show="!sectionLocked" x-cloak>
                                    <button type="button" class="dd-manage-trigger" x-ref="editCompanyButton"
                                        data-company-edit aria-label="Manage companies" aria-haspopup="dialog" aria-controls="editCompanyDialog"
                                        x-bind:disabled="sectionLocked || isSavingCompany" x-on:click="openCompanyDirectory()">
                                        <x-icons.settings width="12" height="12" aria-hidden="true" />
                                        <span>Manage</span>
                                    </button>
                                </div>
                            @endunless
                        </div>
                        @if ($dealerStatusEnabled)
                            <label for="dealer_operational_status" class="ui-field-label self-end" data-dd-dealer-status>Dealer Status</label>
                        @endif

                        <fieldset @class(['ui-field min-w-0', 'ui-field-full' => ! $dealerStatusEnabled]) x-bind:disabled="sectionLocked" @disabled($completedView || $dealerClosed || in_array('dealer-information', $savedCompleteSections, true))>
                            <div
                                class="ui-combobox"
                                @click.outside="closeCompanyDropdown(true)"
                            >
                                <div class="ui-combobox-control">
                                    <span class="ui-combobox-search-icon" aria-hidden="true">
                                        <x-icons.search width="15" height="15" />
                                    </span>

                                    <input
                                        id="company_name_search"
                                        x-ref="companySearchInput"
                                        type="text"
                                        class="ui-input ui-combobox-input"
                                        role="combobox"
                                        autocomplete="off"
                                        placeholder="Search or select a company"
                                        value="{{ $formState['company_name'] }}"
                                        x-model="companyQuery"
                                        @focus="openCompanyDropdown()"
                                        @input="onCompanyQueryInput()"
                                        @keydown="onCompanyKeydown($event)"
                                        :aria-expanded="companyDropdownOpen ? 'true' : 'false'"
                                        aria-autocomplete="list"
                                        aria-controls="company_name_listbox"
                                        :aria-invalid="errors.company_name ? 'true' : null"
                                        aria-describedby="company_name-error"
                                        required
                                    >

                                    @unless ($completedView)
                                    <div class="ui-combobox-actions" x-show="!sectionLocked" x-cloak>
                                        <button
                                            type="button"
                                            class="ui-combobox-icon-btn"
                                            aria-label="Clear selected company"
                                            x-show="companyQuery !== ''"
                                            @click="clearCompany()"
                                            x-cloak
                                        >
                                            <x-icons.x width="14" height="14" />
                                        </button>

                                        <button
                                            type="button"
                                            class="ui-combobox-icon-btn"
                                            aria-label="Toggle company options"
                                            :aria-expanded="companyDropdownOpen ? 'true' : 'false'"
                                            @click="companyDropdownOpen ? closeCompanyDropdown(true) : openCompanyDropdown()"
                                        >
                                            <span class="ui-combobox-chevron" :class="{ 'is-open': companyDropdownOpen }">
                                                <x-icons.chevron-down width="15" height="15" />
                                            </span>
                                        </button>
                                    </div>
                                    @endunless
                                </div>

                                <div
                                    id="company_name_listbox"
                                    class="ui-combobox-menu"
                                    role="listbox"
                                    aria-label="Existing companies"
                                    x-show="companyDropdownOpen"
                                    x-transition.opacity.duration.120ms
                                    x-cloak
                                >
                                    <ul class="ui-combobox-list">
                                        <template x-for="(company, idx) in filteredCompanies" :key="company.id">
                                            <li role="presentation">
                                                <button
                                                    type="button"
                                                    role="option"
                                                    class="ui-combobox-option"
                                                    :aria-selected="companyId === company.id ? 'true' : 'false'"
                                                    :class="{
                                                        'is-highlighted': highlightedIndex === idx,
                                                        'is-selected': companyId === company.id
                                                    }"
                                                    @mouseenter="highlightedIndex = idx"
                                                    @mousedown.prevent="selectCompany(company)"
                                                >
                                                    <span style="min-width: 0; flex: 1 1 auto;">
                                                        <span class="ui-combobox-option-name" x-text="company.name"></span>
                                                    </span>
                                                    <span
                                                        class="ui-combobox-option-check"
                                                        x-show="companyId === company.id"
                                                    >
                                                        <x-icons.check width="15" height="15" />
                                                    </span>
                                                </button>
                                            </li>
                                        </template>
                                    </ul>

                                    <div class="ui-combobox-empty" x-show="filteredCompanies.length === 0">
                                        No matching company found for "<span x-text="companyQuery"></span>".
                                    </div>

                                    <div class="ui-combobox-footer">
                                        <button
                                            type="button"
                                            class="ui-combobox-add-btn"
                                            @mousedown.prevent="openAddCompanyModal(hasExactCompanyMatch ? '' : companyQuery.trim())"
                                        >
                                            <x-icons.plus width="14" height="14" />
                                            <span
                                                x-text="companyQuery.trim() && !hasExactCompanyMatch
                                                    ? 'Register &quot;' + companyQuery.trim() + '&quot; as New Company'
                                                    : 'Register New Company'"
                                            >Register New Company</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <x-ui.field-error
                                id="company_name-error"
                                x-show="errors.company_name !== ''"
                                x-text="errors.company_name"
                                :x-cloak="! $errors->has('company_name')"
                                :message="$errors->first('company_name')"
                            />
                        </fieldset>
                        @if ($dealerStatusEnabled)
                            <x-ui.select
                                id="dealer_operational_status"
                                data-dd-dealer-status
                                :disabled="! $canChangeDealerStatus"
                                :aria-controls="$canChangeDealerStatus ? 'dealerStatusDialog' : null"
                                x-on:change="$el.value = $el.querySelector('option[selected]').value; document.getElementById('dealerStatusDialog').showModal()"
                            >
                                <option value="active" @selected($dealerOperationalStatus === 'active')>Active</option>
                                <option value="closed" @selected($dealerOperationalStatus === 'closed')>Closed</option>
                            </x-ui.select>
                        @endif
                    </div>

                    <fieldset class="dd-form-grid pl-permit-grid-2 dd-dealer-info-grid min-w-0" x-bind:disabled="sectionLocked" @disabled($completedView || $dealerClosed || in_array('dealer-information', $savedCompleteSections, true))>
                        <div class="ui-field ui-field-full">
                            <label for="company_address" class="ui-field-label">Company Address</label>
                            <textarea id="company_address" class="ui-textarea" rows="2" readonly
                                placeholder="Select a company to view its address" :value="selectedCompanyAddress"></textarea>
                        </div>

                        <div class="ui-field">
                            <label for="dealer_name" class="ui-field-label">
                                <span>Dealer Name</span>
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </label>

                            <x-ui.input
                                id="dealer_name"
                                placeholder="e.g., Gateway Lipa Motors"
                                name="dealer_name"
                                type="text"
                                :value="$formState['dealer_name']"
                                x-model="dealerName"
                                x-on:input="onFieldChange('dealer_name', dealerName)"
                                x-bind:aria-invalid="errors.dealer_name ? 'true' : null"
                                aria-describedby="dealer_name-error"
                                autocomplete="organization"
                                required
                            />

                            <x-ui.field-error
                                id="dealer_name-error"
                                x-show="errors.dealer_name !== ''"
                                x-text="errors.dealer_name"
                                :x-cloak="! $errors->has('dealer_name')"
                                :message="$errors->first('dealer_name')"
                            />
                        </div>

                        <div class="ui-field">
                            <label for="property_tenure" class="ui-field-label">Facility Ownership</label>
                            <x-ui.select id="property_tenure" name="property_tenure" :value="$formState['property_tenure'] ?? 'leased'" x-bind:value="propertyTenure" x-on:change="requestPropertyTenureChange($event)">
                                <option value="leased">Lease</option>
                                <option value="owned">Owned</option>
                            </x-ui.select>
                        </div>

                        @include('dnd.dealer-development.partials.facility-field', [
                            'field' => 'facility_classification', 'label' => 'Facility Classification',
                            'model' => 'facilityClassification', 'options' => $facilityClassificationOptions,
                        ])
                        @include('dnd.dealer-development.partials.facility-field', [
                            'field' => 'facility_type', 'label' => 'Facility Type',
                            'model' => 'facilityType', 'options' => $facilityTypeOptions,
                        ])
                        @include('dnd.dealer-development.partials.facility-field', [
                            'field' => 'facility_hub', 'label' => 'Facility Hub',
                            'model' => 'facilityHub', 'options' => array_combine($facilityHubOptions, $facilityHubOptions),
                        ])

                        @if (! $completedView || filled($formState['remarks']))
                        <div class="ui-field">
                            <label for="remarks" class="ui-field-label">Remarks (optional)</label>
                            <x-ui.textarea
                                id="remarks"
                                name="remarks"
                                rows="1"
                                maxlength="2000"
                                placeholder="Add remarks about this dealer"
                                :invalid="false"
                                x-model="remarks"
                                x-on:input="onFieldChange('remarks', $event.target.value)"
                                x-bind:aria-invalid="errors.remarks ? 'true' : null"
                                aria-describedby="remarks-error"
                            >{{ $formState['remarks'] }}</x-ui.textarea>
                            <x-ui.field-error
                                id="remarks-error"
                                x-show="errors.remarks !== ''"
                                x-text="errors.remarks"
                                :x-cloak="! $errors->has('remarks')"
                                :message="$errors->first('remarks')"
                            />
                        </div>
                        @endif

                    </fieldset>
                    @unless ($dealerClosed)
                        @include('dnd.dealer-development.partials.section-actions', ['section' => 'dealer-information'])
                    @endunless

                </x-ui.panel>
            </form>

            @if ($canChangeDealerStatus)
                <x-ui.dialog id="dealerStatusDialog" :title="$dealerOperationalStatus === 'closed' ? 'Reopen this dealer?' : 'Close this dealer?'" size="sm">
                    <p>{{ $dealerOperationalStatus === 'closed' ? 'Dealer work and requests can resume.' : 'DND, Permits, and LTO work and requests will pause. Existing records remain available to view. Lease, Permits, and LTO expiry reminders will continue.' }}</p>
                    <x-slot:footer>
                        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                        <form action="{{ route('dnd.dealer-development.dealer-status.update', $dealerApplicationId) }}" method="POST">
                            @csrf
                            <input type="hidden" name="status" value="{{ $dealerOperationalStatus === 'closed' ? 'active' : 'closed' }}">
                            <input type="hidden" name="confirmed" value="1">
                            <x-ui.button type="submit">{{ $dealerOperationalStatus === 'closed' ? 'Reopen Dealer' : 'Close Dealer' }}</x-ui.button>
                        </form>
                    </x-slot:footer>
                </x-ui.dialog>
            @endif

            @include('dnd.dealer-development.partials.documents-section')
            @endunless

            @include('dnd.dealer-development.partials.lease-details-section')

            @unless ($leaseDirectoryView)
            @include('dnd.dealer-development.partials.project-plan-section')
            @endunless
            <x-slot:rail>
                @if ($leaseDirectoryView)
                    <aside class="pl-lifecycle-rail dd-lease-linked-rail">
                        <div class="pl-lifecycle-head">
                            <h2 class="pl-lifecycle-title">Lease Overview</h2>
                            <div class="ui-field dd-lease-rail-term">
                                    <span class="dd-lease-rail-caption"><x-icons.calendar width="15" height="15" /> Remaining lease period</span>
                                    <strong x-text="leaseOverview.validity || '—'">{{ $leaseDirectoryRow['validity'] ?? '—' }}</strong>
                                    <span x-show="leaseOverview.range" x-text="leaseOverview.range"></span>
                                    <span x-show="leaseOverview.range" x-text="leaseOverview.term_type"></span>
                            </div>
                            <x-ui.button type="button" variant="secondary" aria-haspopup="dialog" aria-controls="leaseDecisionDialog" @click="openLeaseDecision()" x-bind:disabled="isSubmitting || !lease.end_date || requiresNoticeOfAward('lease-details')">Review decision</x-ui.button>
                            <x-ui.button type="button" variant="secondary" size="md" x-cloak
                                x-show="editingSection !== 'lease-details'" x-bind:disabled="isSubmitting || requiresNoticeOfAward('lease-details')"
                                @click="lease.is_shared ? requestSharedLeaseEdit() : requestSectionEdit('lease-details')">
                                <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                                Edit
                            </x-ui.button>
                        </div>
                        <ul class="pl-lifecycle-list">
                            @foreach ($leaseOverviewSites as $linkedSite)
                                @php
                                    $linkedClosed = $linkedSite->isDealerClosed();
                                    $dealerComplete = $linkedSite->dealerApplication->status === 'completed';
                                    $progressTag = $linkedClosed ? 'span' : 'a';
                                @endphp
                                <li class="pl-lifecycle-item">
                                    <span @class(['pl-lifecycle-node', 'is-completed' => ! $linkedClosed, 'dd-lease-node-closed' => $linkedClosed]) aria-hidden="true">
                                        @if ($linkedClosed)<x-icons.lock-keyhole width="15" height="15" />@else<x-icons.check width="15" height="15" />@endif
                                    </span>
                                    <div class="pl-lifecycle-card dd-lease-dealer-card">
                                        <div class="dd-lease-dealer-heading">
                                            @if ($linkedClosed)
                                                <span class="pl-lifecycle-step-title">{{ $linkedSite->operating_name }}</span>
                                            @else
                                                <a class="pl-lifecycle-step-title" href="{{ route('dnd.dealer-development.edit', ['dealerApplication' => $linkedSite->dealerApplication, 'section' => 'lease-details']) }}#section-lease-details">{{ $linkedSite->operating_name }}</a>
                                            @endif
                                            <x-ui.badge :variant="$linkedClosed ? 'cancelled' : 'active'">{{ $linkedClosed ? 'Closed' : 'Active' }}</x-ui.badge>
                                        </div>
                                        <span class="dd-lease-dealer-company">{{ $linkedSite->company?->legal_name ?: 'Company not recorded' }}</span>
                                        <{{ $progressTag }} @class(['pl-checklist-row pl-rail-validity-row dd-lease-dealer-progress', 'pl-rail-document' => ! $linkedClosed])
                                            @unless ($linkedClosed)
                                                href="{{ route($dealerComplete ? 'dnd.dealer-development.completed' : 'dnd.dealer-development.edit', $linkedSite->dealerApplication) }}"
                                                aria-label="Dealer Development for {{ $linkedSite->operating_name }}, {{ $dealerComplete ? 'Completed' : 'Pending' }}"
                                            @endunless
                                        >
                                            <span class="pl-checklist-label">
                                                @if ($dealerComplete)
                                                    <span class="dd-repo-check" aria-hidden="true"><x-icons.circle-check width="13" height="13" /></span>
                                                @else
                                                    <span class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-status-current-accent)]" aria-hidden="true"><x-icons.clock width="13" height="13" /></span>
                                                @endif
                                                <span>Dealer Development</span>
                                            </span>
                                            <span class="pl-rail-validity">{{ $dealerComplete ? 'Completed' : 'Pending' }}</span>
                                        </{{ $progressTag }}>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <div class="dd-rail-actions ui-sticky-section-actions mt-4" x-show="editingSection === 'lease-details'" x-cloak>
                            <x-ui.button type="button" size="sm" variant="secondary" x-bind:disabled="isSubmitting" @click="requestDiscardSection()">Cancel</x-ui.button>
                            <x-ui.button type="button" size="sm" data-save-section="lease-details" x-bind:disabled="isSubmitting || !isDirty" @click="saveEditingSection('lease-details')">
                                <span x-text="isSubmitting && editingSection === 'lease-details' ? 'Saving…' : 'Save Changes'">Save Changes</span>
                            </x-ui.button>
                        </div>
                    </aside>
                @else
                    @include('dnd.dealer-development.partials.lifecycle-rail')
                @endif
            </x-slot:rail>
        </x-ui.resizable-workspace>

        <template x-if="previewMounted">
            <x-ui.file-preview-dialog />
        </template>
        @unless ($completedView)
            @include('dnd.dealer-development.partials.additional-document-dialog')
        @endunless
        <x-ui.dialog id="dealerActionDialog" x-ref="dealerActionDialog" size="sm" variant="danger"
            aria-labelledby="dealerActionDialog-title" aria-describedby="dealerActionDialog-description"
            @close="pendingDealerAction = null">
            <x-slot:icon><x-icons.triangle-alert width="19" height="19" /></x-slot:icon>
            <x-slot:header><h2 id="dealerActionDialog-title" class="ui-dialog-title" x-text="pendingDealerAction?.title"></h2></x-slot:header>
            <p id="dealerActionDialog-description" class="m-0 text-[var(--ui-ink-muted)]" x-text="pendingDealerAction?.message"></p>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" @click="cancelDealerAction()" autofocus>Cancel</x-ui.button>
                <x-ui.button type="button" variant="danger" @click="acceptDealerAction()" x-text="pendingDealerAction?.confirmLabel || 'Confirm'">Confirm</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
        <x-ui.dialog id="documentConfirmationDialog" x-ref="documentConfirmationDialog" size="sm" variant="danger"
            aria-labelledby="documentConfirmationDialog-title" aria-describedby="documentConfirmationDialog-description"
            @close="pendingDocumentUnconfirmation = null">
            <x-slot:icon><x-icons.triangle-alert width="19" height="19" /></x-slot:icon>
            <x-slot:header>
                <h2 id="documentConfirmationDialog-title" class="ui-dialog-title"
                    x-text="pendingDocumentUnconfirmation === 'business_plan' ? 'Remove Business Plan confirmation?' : 'Remove Notice of Award confirmation?'"></h2>
            </x-slot:header>
            <p id="documentConfirmationDialog-description" class="m-0 text-[var(--ui-ink-muted)]">
                <span x-text="pendingDocumentUnconfirmation === 'business_plan' ? 'The Notice of Award and remaining document steps will be locked.' : 'The remaining document steps, Lease Documents, and Project Plan will be locked.'"></span>
                When you save, outstanding document requests to BIR and Permits &amp; Licenses may be cleared. Are you sure you want to remove this confirmation?
            </p>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" @click="cancelDocumentConfirmationRemoval()" autofocus>Cancel</x-ui.button>
                <x-ui.button type="button" variant="danger" @click="acceptDocumentConfirmationRemoval()">Remove Confirmation</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
        @unless ($completedView)
            @include('dnd.dealer-development.partials.facility-option-dialog')
            @include('dnd.dealer-development.partials.city-preset-dialog')
        @endunless

        @unless ($completedView)
            <x-ui.dialog
                id="completeDealerEntryDialog"
                x-ref="completeEntryDialog"
                title="Complete this dealer entry?"
                aria-describedby="completeDealerEntryDescription"
                size="sm"
                :dismissible="false"
                @cancel="if (isSubmitting) $event.preventDefault()"
            >
                <p id="completeDealerEntryDescription" class="m-0 text-[var(--ui-ink-muted)]">
                    Your files and changes are saved. Confirm to mark this dealer entry as Completed.
                </p>
                <x-ui.field-error x-show="completionError" x-text="completionError" x-cloak />

                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSubmitting" autofocus>Cancel</x-ui.button>
                    <x-ui.button type="button" data-save-dialog @click="confirmCompletion()" x-bind:disabled="isSubmitting">Save and Complete</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
        @endunless

        @unless ($completedView)
            <x-ui.dialog
                id="addNewCompanyDialog"
                eyebrow="COMPANY DIRECTORY"
                title="Register New Company"
                size="md"
                variant="info"
            >
            <x-slot:icon>
                <x-icons.building-2 width="19" height="19" />
            </x-slot:icon>

            <form @submit.prevent="saveNewCompany()" novalidate>
                <div style="display: grid; gap: 14px;">
                    <div class="ui-field">
                        <label for="new_company_name" class="ui-field-label">
                            <span>Company Name</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <input
                            id="new_company_name"
                            placeholder="e.g., Example Automotive Corp."
                            type="text"
                            class="ui-input"
                            x-model="newCompanyName"
                            @input="newCompanyError = ''"
                            :aria-invalid="newCompanyError ? 'true' : null"
                            required
                        >
                        <x-ui.field-error
                            x-show="newCompanyError !== ''"
                            x-text="newCompanyError"
                            x-cloak
                        />
                    </div>

                    <div class="ui-field">
                        <label for="new_company_address" class="ui-field-label">
                            <span>Registered Corporate Address</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <textarea
                            id="new_company_address"
                            class="ui-textarea"
                            rows="3"
                            style="min-height: 82px;"
                            placeholder="e.g., 123 Main Street, Makati City"
                            x-model="newCompanyAddress"
                            @input="newCompanyAddressError = ''"
                            :aria-invalid="newCompanyAddressError ? 'true' : null"
                            aria-describedby="new_company_address_error"
                            maxlength="1000"
                            required
                        ></textarea>
                        <x-ui.field-error id="new_company_address_error" x-show="newCompanyAddressError !== ''" x-text="newCompanyAddressError" x-cloak />
                    </div>
                </div>

                <div class="ui-dialog-footer" style="margin: 18px -22px -18px;">
                    <x-ui.button type="button" variant="secondary" x-on:click="closeAddCompanyModal()">
                        Cancel
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary" x-bind:aria-busy="isSavingCompany" x-bind:disabled="isSavingCompany">
                        <x-slot:icon><x-icons.plus width="15" height="15" /></x-slot:icon>
                        <span x-text="isSavingCompany ? 'Registering...' : 'Register Company'">Register Company</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.dialog>
        @endunless

        @unless ($completedView)
            @include('dnd.dealer-development.partials.edit-company-dialog')
        @endunless

        <x-ui.dialog
            id="cancelEntryDialog"
            x-ref="cancelEntryDialog"
            aria-labelledby="cancelEntryDialog-title"
            aria-describedby="cancelEntryDialog-description"
            size="sm"
            variant="danger"
            :dismissible="false"
            @cancel.prevent="cancelPageExit()"
        >
            <x-slot:icon>
                <x-icons.triangle-alert width="19" height="19" />
            </x-slot:icon>
            <x-slot:header>
                <h2 id="cancelEntryDialog-title" class="ui-dialog-title"
                    x-text="isNewDealerMissingIdentity ? 'Dealer information required' : 'Save changes before leaving?'">Save changes before leaving?</h2>
                <p id="cancelEntryDialog-description" class="ui-dialog-description"
                    x-text="isNewDealerMissingIdentity ? missingDealerIdentityMessage : 'You have unsaved changes to this dealer entry.'">You have unsaved changes to this dealer entry.</p>
            </x-slot:header>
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
                <x-ui.button type="button" x-show="isNewDealerMissingIdentity"
                    @click="keepEditingDealerIdentity()">Keep Editing</x-ui.button>
                <x-ui.button type="button" x-show="!isNewDealerMissingIdentity"
                    data-save-dialog x-bind:disabled="savingBeforeExit || isSubmitting" @click="confirmPageExit(true)">
                    <span x-text="savingBeforeExit ? 'Saving…' : 'Save Changes'">Save Changes</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>

        <x-ui.dialog
            id="ownershipChangeDialog"
            x-ref="ownershipChangeDialog"
            aria-labelledby="ownershipChangeDialog-title"
            aria-describedby="ownershipChangeDialog-description"
            size="md"
            variant="danger"
            :dismissible="false"
            @cancel.prevent="cancelPropertyTenureChange()"
        >
            <x-slot:icon>
                <x-icons.triangle-alert width="19" height="19" />
            </x-slot:icon>
            <x-slot:header>
                <h2 id="ownershipChangeDialog-title" class="ui-dialog-title">Change Facility Ownership?</h2>
                <p id="ownershipChangeDialog-description" class="ui-dialog-description"
                    x-text="propertyTenure === 'leased' ? 'Switching from Lease to Owned' : 'Switching from Owned to Lease'">
                    Switching facility ownership
                </p>
            </x-slot:header>
            <x-slot:close>
                <button type="button" class="ui-dialog-close" aria-label="Cancel ownership change" @click="cancelPropertyTenureChange()">
                    <x-icons.x width="20" height="20" aria-hidden="true" />
                </button>
            </x-slot:close>

            <div class="grid gap-3 text-left text-sm text-[var(--ui-ink)]">
                <p class="leading-relaxed">
                    The following data attached to the current
                    <strong x-text="propertyTenure === 'leased' ? 'Lease' : 'Owned'"></strong>
                    record will be <strong class="text-[var(--ui-status-danger,#b91c1c)]">permanently deleted</strong>
                    and reset to blank:
                </p>

                <ul class="grid gap-2 rounded-[var(--ui-radius-md)] border border-red-200 bg-red-50/70 px-4 py-3 text-xs leading-relaxed text-[var(--ui-ink-strong)]">
                    <template x-if="propertyTenure === 'leased'">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-red-500" aria-hidden="true"></span>
                            <span>Attached <strong>Lease Contract</strong>, <strong>Tax Declaration</strong>, and <strong>Real Property Tax (RPT)</strong> documents</span>
                        </li>
                    </template>
                    <template x-if="propertyTenure === 'leased'">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-red-500" aria-hidden="true"></span>
                            <span><strong>Lease terms</strong>, monthly rent, escalation schedule, and renewal details</span>
                        </li>
                    </template>
                    <template x-if="propertyTenure !== 'leased'">
                        <li class="flex items-start gap-2">
                            <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-red-500" aria-hidden="true"></span>
                            <span>Attached <strong>Tax Declaration</strong> and <strong>Real Property Tax (RPT)</strong> documents</span>
                        </li>
                    </template>
                    <li class="flex items-start gap-2">
                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-red-500" aria-hidden="true"></span>
                        <span><strong>Site address</strong>, lot area, city, and region fields</span>
                    </li>
                </ul>

                <p class="text-xs text-[var(--ui-ink-muted)]">
                    This cannot be undone once you click <strong>Save Changes</strong>.
                </p>
            </div>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" @click="cancelPropertyTenureChange()">Cancel</x-ui.button>
                <x-ui.button type="button" variant="danger" @click="confirmPropertyTenureChange()">Change &amp; Delete Data</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>

        <div
            class="dd-toast-stack"
            role="status"
            aria-live="polite"
            aria-relevant="additions"
        >
            <template x-for="toast in toasts" :key="toast.id">
                <x-ui.workflow-toast-card tone="toast.tone" title="toast.title" message="toast.message" dismiss="dismissToast(toast.id)"
                    x-on:mouseenter="pauseToast(toast)" x-on:focusin="pauseToast(toast)"
                    x-on:mouseleave="if (!$el.matches(':focus-within')) scheduleToast(toast)"
                    x-on:focusout="if (!$el.contains($event.relatedTarget) && !$el.matches(':hover')) scheduleToast(toast)" />
            </template>
        </div>
    </div>
</x-app-layout>
