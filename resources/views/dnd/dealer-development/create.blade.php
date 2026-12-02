@php
    $dealerDevelopmentIndexRoute = route('dnd.dealer-development.index');
    $openDocuments = $dealerApplicationId !== null && request()->query('section') === 'documents';
    $initialActiveId = $openDocuments ? 'documents' : 'dealer-information';
    $alpineConfig = [
        'isNewEntry' => $isNewEntry,
        'initialActiveId' => $initialActiveId,
        'initialOpenSections' => $openDocuments ? ['documents' => true] : null,
        'steps' => $steps,
        'companies' => $companies,
        'distributors' => $distributors,
        'companyDocumentsByCompany' => $companyDocumentsByCompany ?? [],
        'initialFiles' => $initialFiles ?? [],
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
        'flashStatus' => session('dealer_development_status'),
    ];
@endphp

<x-app-layout :page-title="$pageTitle">

    <div
        class="dd-entry-page dd-dealer-form"
        x-data="dealerDevelopmentEntry(@js($alpineConfig))"
        @click.window.capture="handleDealerPanelClick($event)"
    >
        <x-ui.sticky-stepper
            class="permit-stepper"
            heading="Dealer Development Requirements"
            :show-percentage="true"
            :show-incomplete-checklist="true"
            :steps="$steps"
            :initial-completion="$initialCompletion"
            :initial-completed-count="$initialCompletedCount"
            :initial-active-id="$initialActiveId"
            aria-label="Dealer Development entry sections"
        >
            <x-slot:action>
                <x-ui.button
                    type="button"
                    size="sm"
                    data-dd-save-progress
                    @click="submitSection('continue', activeStepId)"
                    x-bind:disabled="isSubmitting || (!isDirty && !canCompleteSavedEntry)"
                    x-bind:aria-haspopup="canCompleteSavedEntry ? 'dialog' : null"
                    disabled
                >
                    <x-slot:icon><x-icons.save width="16" height="16" /></x-slot:icon>
                    <span x-text="completedCount === steps.length || activeStepIndex === steps.length - 1 ? 'Save Changes' : 'Save and Continue'">Save and Continue</span>
                </x-ui.button>
            </x-slot:action>
        </x-ui.sticky-stepper>

        @if (session('dealer_development_status'))
            <x-ui.alert variant="success" :dismissible="true" class="mb-4">
                {{ session('dealer_development_status') }}
            </x-ui.alert>
        @endif

        <div class="dd-sections">
            <form
                method="POST"
                action="{{ $storeUrl ?? route('dnd.dealer-development.store') }}"
                novalidate
                @submit.prevent="submitSection('continue', activeStepId)"
            >
                @csrf
                <input type="hidden" name="company_id" :value="companyId" value="{{ $formState['company_id'] }}">
                <input type="hidden" name="company_name" :value="companyName" value="{{ $formState['company_name'] }}">

                <x-ui.panel
                    id="section-dealer-information"
                    data-dd-section="dealer-information"
                    disclosure="dealer-information"
                    :initially-open="$isNewEntry"
                    class="dd-section-anchor dd-section-panel {{ $isNewEntry ? 'dd-new-dealer-info' : '' }}"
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

                    <div class="dd-form-grid">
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
                                                        <span
                                                            class="ui-combobox-option-sub"
                                                            x-show="company.address"
                                                            x-text="company.address"
                                                        ></span>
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
                                <span>Proposed Dealer Name</span>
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
                                <span>Proposed Location</span>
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

                    </div>

                </x-ui.panel>
            </form>

            @include('dnd.dealer-development.partials.documents-section')

            @include('dnd.dealer-development.partials.lease-details-section')

            @include('dnd.dealer-development.partials.project-plan-section')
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
            eyebrow="UNSAVED CHANGES"
            title="Leave Create New Entry?"
            description="You have unsaved changes in Dealer Information. Save as Draft first if you want to keep your progress."
            size="sm"
            variant="danger"
        >
            <x-slot:icon>
                <x-icons.triangle-alert width="19" height="19" />
            </x-slot:icon>

            <p style="margin: 0; color: var(--ui-ink-muted); font-size: 13px; line-height: 1.5;">
                Leaving now will discard any unsaved edits made since your last save.
            </p>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close>
                    Keep Editing
                </x-ui.button>
                <x-ui.button :href="$dealerDevelopmentIndexRoute" variant="danger">
                    Leave Page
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
