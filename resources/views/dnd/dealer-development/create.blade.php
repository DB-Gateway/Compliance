@php
    $dealerDevelopmentIndexRoute = route('dnd.dealer-development.index');
    $requestedSection = request()->query('section');
    $initialActiveId = $dealerApplicationId !== null && in_array($requestedSection, ['documents', 'corporate-documents'], true)
        ? $requestedSection : 'dealer-information';
    $readOnlyDnd = false;
    $sectionPanelVariant = 'dossier';
    $stepsById = array_column($steps, null, 'id');
    $lifecycleSteps = [];
    foreach (\App\Models\DealerApplication::LIFECYCLE_SECTIONS as $id => $label) {
        $step = $stepsById[$id] ?? ['id' => $id, 'anchor' => 'section-'.$id];
        $lifecycleSteps[] = array_replace($step, ['label' => $label]);
    }
    $alpineConfig = [
        'isNewEntry' => $isNewEntry,
        'isCompletedEntry' => ($formState['status'] ?? 'incomplete') === 'completed' && $dealerApplicationId !== null,
        'completedUrl' => $dealerApplicationId ? route('dnd.dealer-development.completed', $dealerApplicationId) : null,
        'initialActiveId' => $initialActiveId,
        'steps' => $lifecycleSteps,
        'savedCompleteSections' => $savedCompleteSections,
        'companies' => $companies,
        'distributors' => $distributors,
        'companyDocumentsByCompany' => $companyDocumentsByCompany ?? [],
        'initialFiles' => $initialFiles ?? [],
        'dealerReference' => $dealerReference,
        'dealerApplicationId' => $dealerApplicationId ?? null,
        'storeUrl' => $storeUrl ?? route('dnd.dealer-development.store'),
        'completionUrl' => $dealerApplicationId ? route('dnd.dealer-development.complete', $dealerApplicationId) : null,
        'readyToComplete' => $dealerApplicationId && $initialCompletedCount === count($steps) && $formState['status'] !== 'completed' && !$errors->any(),
        'companyStoreUrl' => route('dnd.dealer-development.companies.store'),
        'cancelUrl' => $dealerDevelopmentIndexRoute,
        'initial' => $formState,
        'statusDates' => $statusDates,
        'todayDate' => $todayDate,
        'timezone' => config('compliance.sla.timezone', 'Asia/Manila'),
        'hasServerErrors' => $errors->any(),
        'serverErrors' => [
            'company_name' => $errors->first('company_name'),
            'dealer_name' => $errors->first('dealer_name'),
            'proposed_location' => $errors->first('proposed_location'),
            'facility_classification' => $errors->first('facility_classification'),
            'facility_type' => $errors->first('facility_type'),
            'remarks' => $errors->first('remarks'),
        ],
        'flashStatus' => auth()->user()->isSystemAdministrator() ? null : session('dealer_development_status'),
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title dd-entry-title">Dealer Development</h1>
    </x-slot:topbar-header>

    <div
        class="dd-entry-page dd-dealer-form pl-permit-page grid w-full max-w-none gap-4"
        x-data="dealerDevelopmentEntry(@js($alpineConfig))"
        @click.window="guardExitLink($event)"
        @submit.window="guardExitForm($event)"
        @beforeunload.window="warnBeforeUnload($event)"
        @focusin="activeStepId = $event.target.closest('[data-dd-section]')?.dataset.ddSection || activeStepId"
        @click="activeStepId = $event.target.closest('[data-dd-section]')?.dataset.ddSection || activeStepId"
    >
        <header class="dr-overview pl-dealer-overview" x-ref="stickyStepperWrap">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <h2 class="pl-overview-title" x-text="dealerName.trim() || 'Create Dealer'">{{ trim($formState['dealer_name']) ?: 'Create Dealer' }}</h2>
                    <span class="dr-site-chip pl-dealer-reference" x-show="dealerReference" x-text="dealerReference"
                        @if (!$dealerReference) x-cloak @endif>{{ $dealerReference }}</span>
                </div>
                <div class="ml-auto flex items-center gap-2">
                    <span class="text-xs text-[var(--ui-ink-muted)]" role="status" x-cloak
                        x-text="autosaveRequest ? 'Saving changes…' : (savedAt && !isDirty ? 'Saved' : '')"></span>
                    <x-ui.button type="button" size="sm" x-cloak
                        x-show="canCompleteSavedEntry" x-bind:disabled="isSubmitting"
                        aria-haspopup="dialog" @click="openCompletionDialog()">Complete Dealer</x-ui.button>
                </div>
            </div>
            <p class="flex min-w-0 items-start gap-1.5">
                <x-icons.briefcase width="14" height="14" class="mt-0.5 shrink-0" aria-hidden="true" />
                <span>Track this dealer from proposal to turnover.</span>
            </p>
            <x-ui.validation-banner id="dealer-identity-alert" hidden x-ref="dealerIdentityAlert" x-bind:hidden="!showDealerIdentityAlert" tabindex="-1">
                Enter the dealer name and select a company in Dealer Information to start the other sections.
            </x-ui.validation-banner>
        </header>

        @if (session('dealer_development_status'))
            <x-ui.alert variant="success" :dismissible="true" class="mb-4">
                {{ session('dealer_development_status') }}
            </x-ui.alert>
        @endif

        <div class="pl-permits-workspace">
        <div class="pl-permits-main">
            <form
                method="POST"
                action="{{ $storeUrl ?? route('dnd.dealer-development.store') }}"
                novalidate
                @submit.prevent="saveEditingSection('dealer-information')"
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

                    <div
                        class="ui-validation-banner"
                        style="margin-top: 0; margin-bottom: 16px;"
                        role="alert"
                        x-show="validationSummary !== ''"
                        @if (! $errors->any()) x-cloak @endif
                    >
                        <span class="ui-validation-banner-icon" aria-hidden="true">
                            <x-icons.triangle-alert width="16" height="16" />
                        </span>
                        <span x-text="validationSummary">
                            {{ $errors->any() ? 'Please complete the required fields in Dealer Information before continuing.' : '' }}
                        </span>
                    </div>

                    <fieldset class="dd-form-grid pl-permit-grid-2 min-w-0" x-bind:disabled="sectionLocked" @disabled(in_array('dealer-information', $savedCompleteSections, true))>
                        <div class="ui-field ui-field-full">
                            <div class="dd-field-label-row">
                                <label for="company_name_search" class="ui-field-label">
                                    <span>Company Name</span>
                                    <span class="ui-field-required" aria-hidden="true">*</span>
                                    <span class="sr-only">(Required)</span>
                                </label>

                                <button
                                    type="button"
                                    class="dd-inline-action-link"
                                    @click="openAddCompanyModal()"
                                >
                                    <x-icons.plus width="13" height="13" />
                                    <span>Register New Company</span>
                                </button>
                            </div>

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
                                        placeholder="Search or select a registered company..."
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

                                    <div class="ui-combobox-actions">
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

                            <p
                                id="company_name-error"
                                class="ui-field-error"
                                role="alert"
                                x-show="errors.company_name !== ''"
                                x-text="errors.company_name"
                                @if (! $errors->has('company_name')) x-cloak @endif
                            >{{ $errors->first('company_name') }}</p>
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

                            <p
                                id="dealer_name-error"
                                class="ui-field-error"
                                role="alert"
                                x-show="errors.dealer_name !== ''"
                                x-text="errors.dealer_name"
                                @if (! $errors->has('dealer_name')) x-cloak @endif
                            >{{ $errors->first('dealer_name') }}</p>
                        </div>

                        <div class="ui-field">
                            <label for="proposed_location" class="ui-field-label">
                                <span>Location</span>
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </label>

                            <x-ui.input
                                id="proposed_location"
                                placeholder="e.g., Barangay Marawoy, Lipa City, Batangas"
                                name="proposed_location"
                                type="text"
                                :value="$formState['proposed_location']"
                                x-model="proposedLocation"
                                x-on:input="onFieldChange('proposed_location', proposedLocation)"
                                x-bind:aria-invalid="errors.proposed_location ? 'true' : null"
                                aria-describedby="proposed_location-error"
                                required
                            />

                            <p
                                id="proposed_location-error"
                                class="ui-field-error"
                                role="alert"
                                x-show="errors.proposed_location !== ''"
                                x-text="errors.proposed_location"
                                @if (! $errors->has('proposed_location')) x-cloak @endif
                            >{{ $errors->first('proposed_location') }}</p>
                        </div>

                        <div class="ui-field">
                            <label for="facility_classification" class="ui-field-label">
                                <span>Facility Classification</span>
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </label>

                            <x-ui.select
                                id="facility_classification"
                                name="facility_classification"
                                x-model="facilityClassification"
                                x-on:change="onFieldChange('facility_classification', facilityClassification)"
                                x-bind:aria-invalid="errors.facility_classification ? 'true' : null"
                                aria-describedby="facility_classification-error"
                                required
                            >
                                <option value="">Select facility classification</option>
                                @if ($hasLegacy4sClassification)
                                    <option value="{{ \App\Models\Site::LEGACY_4S_CLASSIFICATION_LABEL }}" disabled @selected($formState['facility_classification'] === \App\Models\Site::LEGACY_4S_CLASSIFICATION_LABEL)>4S</option>
                                @endif
                                @foreach ($facilityClassificationOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($formState['facility_classification'] === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </x-ui.select>

                            <p
                                id="facility_classification-error"
                                class="ui-field-error"
                                role="alert"
                                x-show="errors.facility_classification !== ''"
                                x-text="errors.facility_classification"
                                @if (! $errors->has('facility_classification')) x-cloak @endif
                            >{{ $errors->first('facility_classification') }}</p>
                        </div>

                        <div class="ui-field">
                            <label for="facility_type" class="ui-field-label">
                                <span>Facility Type</span>
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </label>

                            <x-ui.select
                                id="facility_type"
                                name="facility_type"
                                x-model="facilityType"
                                x-on:change="onFieldChange('facility_type', facilityType)"
                                x-bind:aria-invalid="errors.facility_type ? 'true' : null"
                                aria-describedby="facility_type-error"
                                required
                            >
                                <option value="">Select facility type</option>
                                @foreach ($facilityTypeOptions as $value => $label)
                                    <option value="{{ $value }}" @selected($formState['facility_type'] === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </x-ui.select>

                            <p
                                id="facility_type-error"
                                class="ui-field-error"
                                role="alert"
                                x-show="errors.facility_type !== ''"
                                x-text="errors.facility_type"
                                @if (! $errors->has('facility_type')) x-cloak @endif
                            >{{ $errors->first('facility_type') }}</p>
                        </div>

                        <div class="ui-field ui-field-full">
                            <label for="remarks" class="ui-field-label">
                                <span>Remarks</span>
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required)</span>
                            </label>
                            <x-ui.textarea
                                id="remarks"
                                name="remarks"
                                rows="3"
                                maxlength="2000"
                                placeholder="Add remarks about this dealer"
                                :invalid="false"
                                x-model="remarks"
                                x-on:input="onFieldChange('remarks', $event.target.value)"
                                x-bind:aria-invalid="errors.remarks ? 'true' : null"
                                aria-describedby="remarks-error"
                                required
                            >{{ $formState['remarks'] }}</x-ui.textarea>
                            <p
                                id="remarks-error"
                                class="ui-field-error"
                                role="alert"
                                x-show="errors.remarks !== ''"
                                x-text="errors.remarks"
                                @if (! $errors->has('remarks')) x-cloak @endif
                            >{{ $errors->first('remarks') }}</p>
                        </div>

                    </fieldset>
                    @include('dnd.dealer-development.partials.section-actions', ['section' => 'dealer-information'])

                </x-ui.panel>
            </form>

            @include('dnd.dealer-development.partials.documents-section')

            <x-ui.panel variant="dossier" title="Documents from Other Dept." id="section-corporate-documents"
                data-dd-section="corporate-documents"
                @focusin.capture="autosaveChanges()" @pointerdown.capture="autosaveChanges()"
                class="dd-section-anchor dd-section-panel"
                x-bind:class="sectionPanelClasses('corporate-documents')">
                <x-slot:icon><x-icons.file-text width="18" height="18" /></x-slot:icon>
                <x-slot:actions>
                    <div class="pl-permit-panel-badges">
                        @include('dnd.dealer-development.partials.section-status', ['complete' => 'isCorporateDocumentsComplete', 'started' => 'hasCorporateDocumentsActivity'])
                    </div>
                </x-slot:actions>
                <div id="part-d-other-documents" class="grid gap-4">
                    <x-ui.table caption="Documents from Other Dept." class="dd-corporate-docs-table">
                        <x-slot:head>
                            <tr>
                                <th scope="col">Document</th>
                                <th scope="col">Status</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </x-slot:head>
                        <template x-for="doc in corporateDocumentsList" :key="doc.type">
                            <tr :data-corporate-doc="doc.type"
                                :class="{ 'cursor-pointer': doc.available }"
                                @click="if (doc.available) openCorporateDocPreview(doc)">
                                <td data-label="Document">
                                    <div class="dd-corporate-doc-cell">
                                        <span class="dd-repo-check" :class="{ 'is-pending': !doc.available }" aria-hidden="true">
                                            <x-icons.clock width="15" height="15" x-show="!doc.available" />
                                            <x-icons.circle-check width="15" height="15" x-show="doc.available" x-cloak />
                                        </span>
                                        <span x-show="!doc.available" class="dd-corporate-doc-title" x-text="doc.title"></span>
                                        <button type="button" x-show="doc.available" x-cloak
                                            class="dd-corporate-doc-title text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
                                            @click.stop="openCorporateDocPreview(doc)" :aria-label="'Preview ' + doc.title" x-text="doc.title"></button>
                                    </div>
                                </td>
                                <td data-label="Status">
                                    <span class="ui-badge ui-badge-sm"
                                        :class="doc.available ? 'ui-badge-resolved' : 'ui-badge-pending'"
                                        x-text="doc.available ? 'Completed' : 'Pending'"></span>
                                </td>
                                <td data-label="Actions">
                                    <div class="dd-corporate-doc-actions">
                                        <a class="dd-view-pdf-btn" x-show="doc.available" x-cloak
                                            :href="doc.download_url" @click.stop :aria-label="'Download ' + doc.title">
                                            <x-icons.download width="13" height="13" class="text-[var(--ui-crimson-600)]" aria-hidden="true" />
                                            <span x-text="doc.file_name?.toLowerCase().endsWith('.pdf') ? 'PDF' : 'Download'"></span>
                                        </a>
                                        <span x-show="!doc.available" class="text-[var(--ui-ink-subtle)]">—</span>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </x-ui.table>
                    <div>
                        <x-ui.button href="#part-e-dispatch" variant="secondary" size="sm">
                            Go to dispatch
                        </x-ui.button>
                    </div>
                </div>
            </x-ui.panel>

            @include('dnd.dealer-development.partials.lease-details-section')

            @include('dnd.dealer-development.partials.project-plan-section')
        </div>

            @include('dnd.dealer-development.partials.lifecycle-rail')
        </div>

        <x-ui.file-preview-dialog />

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
            <p class="ui-field-error" role="alert" x-show="completionError" x-text="completionError" x-cloak></p>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSubmitting" autofocus>Cancel</x-ui.button>
                <x-ui.button type="button" @click="confirmCompletion()" x-bind:disabled="isSubmitting">Save and Complete</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>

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
                        <p
                            class="ui-field-error"
                            role="alert"
                            x-show="newCompanyError !== ''"
                            x-text="newCompanyError"
                            x-cloak
                        ></p>
                    </div>

                    <div class="ui-field">
                        <label for="new_company_address" class="ui-field-label">
                            <span>Registered Corporate Address</span>
                        </label>
                        <textarea
                            id="new_company_address"
                            class="ui-textarea"
                            rows="3"
                            style="min-height: 82px;"
                            placeholder="Corporate office address (optional)"
                            x-model="newCompanyAddress"
                        ></textarea>
                    </div>
                </div>

                <div class="ui-dialog-footer" style="margin: 18px -22px -18px;">
                    <x-ui.button type="button" variant="secondary" x-on:click="closeAddCompanyModal()">
                        Cancel
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary" x-bind:disabled="isSavingCompany">
                        <x-slot:icon><x-icons.plus width="15" height="15" /></x-slot:icon>
                        <span x-text="isSavingCompany ? 'Registering...' : 'Register Company'">Register Company</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.dialog>

        <x-ui.dialog
            id="cancelEntryDialog"
            x-ref="cancelEntryDialog"
            title="Save changes before leaving?"
            description="You have unsaved changes to this dealer entry."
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
                    x-bind:disabled="savingBeforeExit || (isSubmitting && !autosaveRequest)" @click="confirmPageExit(true)">
                    <span x-text="savingBeforeExit ? 'Saving…' : 'Save Changes'">Save Changes</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>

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
</x-app-layout>
