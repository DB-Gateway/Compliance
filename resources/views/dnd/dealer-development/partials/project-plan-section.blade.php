@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
    $ocularInspectionStatus = $formState['project_plan']['ocular_inspection_status'];
    $ocularInspectionYesValue = $ocularInspectionCompleted ? $ocularInspectionStatus : 'completed';
    $architecturalApprovalStatus = $formState['project_plan']['architectural_approval_status'];
@endphp

<x-ui.panel
    id="section-project-plan-billing"
    data-dd-section="project-plan-billing"
    disclosure="project-plan-billing"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('project-plan-billing')"
    title="Project Plan"
    description="Civil works, architectural compliance, contractor awards, and building permits."
    title-id="project-plan-heading"
>
    <x-slot:icon>
        <x-icons.briefcase width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span x-show="isProjectPlanOverdue" x-cloak>
            <x-ui.badge variant="danger" size="sm" :dot="true">Overdue</x-ui.badge>
        </span>
        @include('dnd.dealer-development.partials.section-status', ['complete' => 'isProjectPlanComplete', 'started' => 'hasProjectPlanActivity'])
    </x-slot:actions>

    <div
        class="ui-validation-banner"
        style="margin-top: 0; margin-bottom: 16px;"
        role="alert"
        x-show="projectPlanValidationSummary !== ''"
        x-cloak
    >
        <span class="ui-validation-banner-icon" aria-hidden="true">
            <x-icons.triangle-alert width="16" height="16" />
        </span>
        <span x-text="projectPlanValidationSummary"></span>
    </div>

    <div class="dd-parts-stack dd-project-layout">
        {{-- 1. PROJECT TIMELINE & SCOPE --}}
        <section class="dd-part" aria-labelledby="pp-timeline-heading">
            <div class="dd-part-head">
                <h3 id="pp-timeline-heading" class="dd-part-title">1. Project Timeline &amp; Scope</h3>
            </div>

            <div class="dd-project-timeline-grid">
                <div class="ui-field">
                    <label for="pp_project_type" class="ui-field-label">
                        <span>Project Type</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.select
                        id="pp_project_type"
                        name="project_plan[project_type]"
                        :disabled="$readOnlyDnd"
                        x-model="projectPlan.project_type"
                        x-on:change="onProjectPlanFieldChange('project_type', projectPlan.project_type)"
                        x-bind:aria-invalid="projectPlanErrors.project_type ? 'true' : null"
                        aria-describedby="pp_project_type-error"
                        required
                    >
                        <option value="">Select project type</option>
                        @foreach ($projectTypeOptions as $value => $label)
                            <option value="{{ $value }}" @selected($formState['project_plan']['project_type'] === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <p
                        id="pp_project_type-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.project_type !== ''"
                        x-text="projectPlanErrors.project_type"
                        x-cloak
                    ></p>
                </div>

                <div class="ui-field">
                    <label for="pp_start_date" class="ui-field-label">Project Start Date</label>
                    <x-ui.input
                        id="pp_start_date"
                        name="project_plan[start_date]"
                        type="date"
                        :value="$formState['project_plan']['start_date']"
                        :disabled="$readOnlyDnd"
                        x-model="projectPlan.start_date"
                        x-on:input="onProjectPlanFieldChange('start_date', projectPlan.start_date)"
                    />
                </div>

                <div class="ui-field">
                    <label for="pp_actual_end_date" class="ui-field-label">Project End Date</label>
                    <x-ui.input
                        id="pp_actual_end_date"
                        name="project_plan[actual_end_date]"
                        type="date"
                        :value="$formState['project_plan']['actual_end_date']"
                        :disabled="$readOnlyDnd"
                        x-model="projectPlan.actual_end_date"
                        x-bind:min="projectPlan.start_date || null"
                        x-on:input="onProjectPlanFieldChange('actual_end_date', projectPlan.actual_end_date)"
                        x-bind:aria-invalid="projectPlanErrors.actual_end_date ? 'true' : null"
                        aria-describedby="pp_actual_end_date-error"
                    />
                    <p id="pp_actual_end_date-error" class="ui-field-error" role="alert"
                       x-show="projectPlanErrors.actual_end_date" x-text="projectPlanErrors.actual_end_date" x-cloak></p>
                </div>

                <div class="ui-field">
                    <label for="pp_turnover_date" class="ui-field-label">Project Turnover Date</label>
                    <x-ui.input
                        id="pp_turnover_date"
                        name="project_plan[turnover_date]"
                        type="date"
                        :value="$formState['project_plan']['turnover_date']"
                        :disabled="$readOnlyDnd"
                        x-model="projectPlan.turnover_date"
                        x-bind:min="projectPlan.actual_end_date || null"
                        x-on:input="onProjectPlanFieldChange('turnover_date', projectPlan.turnover_date)"
                        x-bind:aria-invalid="projectPlanErrors.turnover_date ? 'true' : null"
                        aria-describedby="pp_turnover_date-error"
                    />
                    <p
                        id="pp_turnover_date-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.turnover_date !== ''"
                        x-text="projectPlanErrors.turnover_date"
                        x-cloak
                    ></p>
                    <label for="pp_punch_list_resolved" class="ui-field-label">
                        <input id="pp_punch_list_resolved" type="checkbox" name="project_plan[punch_list_resolved]"
                            value="1" @checked($formState['project_plan']['punch_list_resolved']) @disabled($readOnlyDnd)
                            x-model="projectPlan.punch_list_resolved"
                            @change="onProjectPlanFieldChange('punch_list_resolved', $event.target.checked)"
                            :aria-invalid="projectPlanErrors.punch_list_resolved ? 'true' : null"
                            aria-describedby="pp_punch_list_resolved-error">
                        All punch-list items resolved
                    </label>
                    <p id="pp_punch_list_resolved-error" class="ui-field-error" role="alert"
                       x-show="projectPlanErrors.punch_list_resolved" x-text="projectPlanErrors.punch_list_resolved" x-cloak></p>
                </div>
            </div>
        </section>

        {{-- 2. SITE OCCULAR & ARCHITECTURAL PLANS --}}
        <section class="dd-part" aria-labelledby="pp-inspection-arch-heading">
            <div class="dd-part-head">
                <h3 id="pp-inspection-arch-heading" class="dd-part-title">2. Site Occular &amp; Architectural Plans</h3>
            </div>

            <div class="dd-part-grid-2">
                <div class="dd-part-box">
                    <div class="ui-field dd-project-plan-choice-field">
                        <div class="dd-acceptance-row" role="radiogroup" aria-labelledby="pp_ocular_inspection_label">
                            <span id="pp_ocular_inspection_label" class="dd-acceptance-question">Is Site Occular Completed?</span>

                            <div class="dd-choice-group">
                                @foreach ([$ocularInspectionYesValue => 'Yes', 'pending' => 'No'] as $value => $label)
                                    <label @class(['dd-choice-pill', 'is-yes' => $label === 'Yes'])>
                                        <input
                                            type="radio"
                                            name="project_plan[ocular_inspection_status]"
                                            value="{{ $value }}"
                                            class="dd-choice-input"
                                            @checked($ocularInspectionStatus === $value)
                                            @disabled($readOnlyDnd)
                                            x-model="projectPlan.ocular_inspection_status"
                                            @change="onProjectPlanFieldChange('ocular_inspection_status', $event.target.value)"
                                        >
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="ui-field">
                        <span class="ui-field-label">Inspection Report Upload</span>
                        <x-ui.file-dropzone
                            id="pp_ocular_inspection_report_input"
                            title="{{ $readOnlyDnd ? 'Ocular Inspection Report' : 'Drop Ocular Inspection Report' }}"
                            model="projectPlan.ocular_inspection_report_file"
                            accept=".pdf,.png,.jpg,.jpeg"
                            formats="PDF, PNG or JPEG"
                            :readonly="$readOnlyDnd"
                        />
                    </div>
                </div>

                <div class="dd-part-box">
                    <div class="ui-field dd-project-plan-choice-field">
                        <div class="dd-acceptance-row dd-architectural-approval" role="radiogroup" aria-labelledby="pp_architectural_approval_label">
                            <div>
                                <span id="pp_architectural_approval_label" class="dd-acceptance-question">Who Approved the Architectural Design?</span>
                                @if ($architecturalApprovalStatus === 'approved_both')
                                    <small
                                        class="dd-project-plan-choice-note"
                                        title="{{ $architecturalApprovalOptions['approved_both'] }}"
                                        x-show="projectPlan.architectural_approval_status === 'approved_both'"
                                    >Both approved</small>
                                @endif
                            </div>

                            <div class="dd-choice-group">
                                @foreach (['approved_gateway' => 'Gateway', 'approved_distributor' => 'Distributor'] as $value => $label)
                                    <label class="dd-choice-pill">
                                        <input
                                            type="radio"
                                            name="project_plan[architectural_approval_status]"
                                            value="{{ $value }}"
                                            class="dd-choice-input"
                                            @checked($architecturalApprovalStatus === $value)
                                            @disabled($readOnlyDnd)
                                            x-model="projectPlan.architectural_approval_status"
                                            @change="onProjectPlanFieldChange('architectural_approval_status', $event.target.value)"
                                        >
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="ui-field">
                        <span class="ui-field-label">Final Architectural Blueprint</span>
                        <x-ui.file-dropzone
                            id="pp_final_architectural_plan_input"
                            title="{{ $readOnlyDnd ? 'Final CAD / Blueprint Package' : 'Drop Final CAD / Blueprint Package' }}"
                            model="projectPlan.final_architectural_plan_file"
                            accept=".pdf,.dwg,.dxf,.zip,.png,.jpg,.jpeg"
                            formats="PDF, DWG, DXF, ZIP, PNG or JPEG"
                            :readonly="$readOnlyDnd"
                        />
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. GENERAL CONTRACTORS & BIDDING --}}
        <section class="dd-part" aria-labelledby="pp-contractors-heading">
            <div class="dd-part-head">
                <h3 id="pp-contractors-heading" class="dd-part-title">3. General Contractors &amp; Bidding</h3>
                @unless ($readOnlyDnd)
                    <button
                        type="button"
                        class="dd-inline-action-link"
                        @click="addContractor()"
                    >
                        <x-icons.plus width="14" height="14" />
                        <span>Add Contractor</span>
                    </button>
                @endunless
            </div>

            <div class="dd-contractor-stack">
                <template x-for="(contractor, index) in projectPlan.contractors" :key="index">
                    <div class="dd-part-box">
                        <div class="dd-contractor-grid">
                            <div class="ui-field">
                                <label :for="'pp_contractor_name_' + index" class="ui-field-label">Contractor Name</label>
                                <input
                                    :id="'pp_contractor_name_' + index"
                                    type="text"
                                    class="ui-input"
                                    placeholder="e.g., Vanguard BuildCorp"
                                    @disabled($readOnlyDnd)
                                    x-model="contractor.name"
                                    @input="onProjectPlanFieldChange('contractors', contractor.name)"
                                >
                            </div>

                            <div class="ui-field">
                                <label :for="'pp_contractor_awarded_' + index" class="ui-field-label">Awarded Winning Bid?</label>
                                <select
                                    :id="'pp_contractor_awarded_' + index"
                                    class="ui-select"
                                    @disabled($readOnlyDnd)
                                    x-model="contractor.awarded"
                                    @change="onContractorAwardChange(index)"
                                >
                                    <option value="no">No (Participating Bidder)</option>
                                    <option value="yes">Yes (Primary Builder)</option>
                                </select>
                            </div>

                            <div class="ui-field">
                                <label :for="'pp_contractor_reason_' + index" class="ui-field-label">Reason for Award / Note</label>
                                <input
                                    :id="'pp_contractor_reason_' + index"
                                    type="text"
                                    class="ui-input"
                                    placeholder="Lowest compliant bid or single-bid justification"
                                    @disabled($readOnlyDnd)
                                    x-model="contractor.award_reason"
                                    @input="onProjectPlanFieldChange('contractors', contractor.award_reason)"
                                >
                            </div>
                        </div>

                        <div class="dd-contractor-meta-row">
                            <div class="dd-contractor-uploads">
                                <div class="ui-field">
                                    @unless ($readOnlyDnd)
                                        <label
                                            class="dd-dropzone is-compact"
                                            :for="'pp_contractor_proposal_' + index"
                                            :class="{ 'has-file': Boolean(contractor.proposal_file) }"
                                        >
                                            <input
                                                :id="'pp_contractor_proposal_' + index"
                                                type="file"
                                                class="dd-dropzone-input"
                                                accept=".pdf,.xlsx,.doc,.docx"
                                                :aria-labelledby="'pp_contractor_proposal_' + index + '-title'"
                                                :aria-describedby="'pp_contractor_proposal_' + index + '-hint'"
                                                @change="onContractorFileSelected(index, 'proposal_file', $event)"
                                            >
                                            <span class="dd-dropzone-icon" aria-hidden="true">
                                                <span x-show="!contractor.proposal_file">
                                                    <x-icons.paperclip width="20" height="20" />
                                                </span>
                                                <span x-show="Boolean(contractor.proposal_file)" x-cloak>
                                                    <x-icons.circle-check width="20" height="20" />
                                                </span>
                                            </span>
                                            <span :id="'pp_contractor_proposal_' + index + '-title'" class="dd-dropzone-title">Bid Proposal</span>
                                            <span :id="'pp_contractor_proposal_' + index + '-hint'" class="dd-dropzone-sub">Drop or choose a file &middot; PDF, Excel or Word</span>
                                        </label>
                                    @else
                                        <div class="dd-dropzone-file-row is-compact" x-show="!Boolean(contractor.proposal_file)">
                                            <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                                                <x-icons.paperclip width="15" height="15" />
                                                <span>Bid Proposal — Not uploaded yet</span>
                                            </span>
                                        </div>
                                    @endunless
                                    <div class="dd-dropzone-file-row is-compact" x-show="Boolean(contractor.proposal_file)" x-cloak>
                                        <button
                                            type="button"
                                            class="dd-dropzone-file-trigger"
                                            aria-label="View uploaded Bid Proposal"
                                            @click="openUploadedFileModal('pp_contractor_proposal_' + index, contractor.proposal_file, 'Bid Proposal')"
                                        >
                                            <x-icons.paperclip width="15" height="15" />
                                            <span class="dd-dropzone-filename" x-text="contractor.proposal_file" :title="contractor.proposal_file"></span>
                                        </button>
                                        @unless ($readOnlyDnd)
                                            <button
                                                type="button"
                                                class="dd-dropzone-remove"
                                                aria-label="Remove Bid Proposal"
                                                @click="clearContractorFile(index, 'proposal_file', 'pp_contractor_proposal_' + index)"
                                            >
                                                Remove
                                            </button>
                                        @endunless
                                    </div>
                                </div>

                                <div class="ui-field">
                                    @unless ($readOnlyDnd)
                                        <label
                                            class="dd-dropzone is-compact"
                                            :for="'pp_contractor_inspection_' + index"
                                            :class="{ 'has-file': Boolean(contractor.inspection_report_file) }"
                                        >
                                            <input
                                                :id="'pp_contractor_inspection_' + index"
                                                type="file"
                                                class="dd-dropzone-input"
                                                accept=".pdf,.png,.jpg,.jpeg"
                                                :aria-labelledby="'pp_contractor_inspection_' + index + '-title'"
                                                :aria-describedby="'pp_contractor_inspection_' + index + '-hint'"
                                                @change="onContractorFileSelected(index, 'inspection_report_file', $event)"
                                            >
                                            <span class="dd-dropzone-icon" aria-hidden="true">
                                                <span x-show="!contractor.inspection_report_file">
                                                    <x-icons.file-text width="20" height="20" />
                                                </span>
                                                <span x-show="Boolean(contractor.inspection_report_file)" x-cloak>
                                                    <x-icons.circle-check width="20" height="20" />
                                                </span>
                                            </span>
                                            <span :id="'pp_contractor_inspection_' + index + '-title'" class="dd-dropzone-title">Site Inspection Report</span>
                                            <span :id="'pp_contractor_inspection_' + index + '-hint'" class="dd-dropzone-sub">Drop or choose a file &middot; PDF, PNG or JPEG</span>
                                        </label>
                                    @else
                                        <div class="dd-dropzone-file-row is-compact" x-show="!Boolean(contractor.inspection_report_file)">
                                            <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                                                <x-icons.file-text width="15" height="15" />
                                                <span>Site Inspection Report — Not uploaded yet</span>
                                            </span>
                                        </div>
                                    @endunless
                                    <div class="dd-dropzone-file-row is-compact" x-show="Boolean(contractor.inspection_report_file)" x-cloak>
                                        <button
                                            type="button"
                                            class="dd-dropzone-file-trigger"
                                            aria-label="View uploaded Site Inspection Report"
                                            @click="openUploadedFileModal('pp_contractor_inspection_' + index, contractor.inspection_report_file, 'Site Inspection Report')"
                                        >
                                            <x-icons.paperclip width="15" height="15" />
                                            <span class="dd-dropzone-filename" x-text="contractor.inspection_report_file" :title="contractor.inspection_report_file"></span>
                                        </button>
                                        @unless ($readOnlyDnd)
                                            <button
                                                type="button"
                                                class="dd-dropzone-remove"
                                                aria-label="Remove Site Inspection Report"
                                                @click="clearContractorFile(index, 'inspection_report_file', 'pp_contractor_inspection_' + index)"
                                            >
                                                Remove
                                            </button>
                                        @endunless
                                    </div>
                                </div>
                            </div>

                            @unless ($readOnlyDnd)
                                <button
                                    type="button"
                                    class="dd-dropzone-remove"
                                    x-show="projectPlan.contractors.length > 1"
                                    @click="removeContractor(index)"
                                    x-cloak
                                >
                                    Remove Contractor
                                </button>
                            @endunless
                        </div>
                    </div>
                </template>
            </div>

            <p
                id="pp_contractors-error"
                class="ui-field-error"
                role="alert"
                x-show="projectPlanErrors.contractors !== ''"
                x-text="projectPlanErrors.contractors"
                x-cloak
            ></p>

            <div
                class="dd-part-box"
                x-show="projectPlan.contractors.length > 1 || Boolean(projectPlan.bid_comparison_file)"
                x-cloak
            >
                <div class="ui-field">
                    <span class="ui-field-label">Bid Comparison Sheet (Required for Multiple Bids)</span>
                    <x-ui.file-dropzone
                        id="pp_bid_comparison_input"
                        title="{{ $readOnlyDnd ? 'Bid Comparison Sheet' : 'Upload Bid Comparison Sheet' }}"
                        model="projectPlan.bid_comparison_file"
                        accept=".pdf,.xlsx,.xls,.doc,.docx"
                        formats="PDF, Excel or Word"
                        :readonly="$readOnlyDnd"
                        x-on:change="onProjectPlanFieldChange('bid_comparison_file', projectPlan.bid_comparison_file)"
                    />
                    <p
                        id="pp_bid_comparison_file-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.bid_comparison_file !== ''"
                        x-text="projectPlanErrors.bid_comparison_file"
                        x-cloak
                    ></p>
                </div>
            </div>
        </section>

        {{-- 4. GOVERNMENT PERMITS & ENGINEERING DISCIPLINES --}}
        <section class="dd-part" aria-labelledby="pp-permits-disciplines-heading">
            <div class="dd-part-head">
                <h3 id="pp-permits-disciplines-heading" class="dd-part-title">4. Government Permits &amp; Engineering Disciplines</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="dd-permit-group">
                        <div class="dd-permit-subrow">
                            <div class="ui-field">
                                <label for="pp_building_permit_number" class="ui-field-label">Building Permit Number</label>
                                <x-ui.input
                                    id="pp_building_permit_number"
                                    name="project_plan[building_permit_number]"
                                    type="text"
                                    placeholder="BP-2025-XXXX"
                                    :value="$formState['project_plan']['building_permit_number']"
                                    :disabled="$readOnlyDnd"
                                    x-model="projectPlan.building_permit_number"
                                    x-on:input="onProjectPlanFieldChange('building_permit_number', projectPlan.building_permit_number)"
                                    x-bind:aria-invalid="projectPlanErrors.building_permit_number ? 'true' : null"
                                    aria-describedby="pp_building_permit_number-error"
                                />
                                <p
                                    id="pp_building_permit_number-error"
                                    class="ui-field-error"
                                    role="alert"
                                    x-show="projectPlanErrors.building_permit_number !== ''"
                                    x-text="projectPlanErrors.building_permit_number"
                                    x-cloak
                                ></p>
                            </div>

                            <div class="ui-field">
                                <label for="pp_building_permit_date" class="ui-field-label">Date</label>
                                <x-ui.input
                                    id="pp_building_permit_date"
                                    name="project_plan[building_permit_date]"
                                    type="date"
                                    :value="$formState['project_plan']['building_permit_date']"
                                    :disabled="$readOnlyDnd"
                                    x-model="projectPlan.building_permit_date"
                                    x-on:input="onProjectPlanFieldChange('building_permit_date', projectPlan.building_permit_date)"
                                    x-bind:aria-invalid="projectPlanErrors.building_permit_date ? 'true' : null"
                                />
                                <p
                                    class="ui-field-error"
                                    role="alert"
                                    x-show="projectPlanErrors.building_permit_date !== ''"
                                    x-text="projectPlanErrors.building_permit_date"
                                    x-cloak
                                ></p>
                            </div>
                        </div>

                        <div class="ui-field">
                            <span class="ui-field-label">Building Permit File</span>
                            <x-ui.file-dropzone
                                id="pp_building_permit_file_input"
                                title="Building Permit"
                                model="projectPlan.building_permit_file"
                                accept=".pdf,.png,.jpg,.jpeg"
                                formats="PDF, PNG or JPEG"
                                :compact="true"
                                :readonly="$readOnlyDnd"
                                on-change="onProjectPlanFileSelected('building_permit_file', $event)"
                                on-remove="clearProjectPlanFile('building_permit_file', 'pp_building_permit_file_input')"
                            >
                                <x-slot:icon>
                                    <x-icons.file-text width="20" height="20" />
                                </x-slot:icon>
                            </x-ui.file-dropzone>
                            <p
                                class="ui-field-error"
                                role="alert"
                                x-show="projectPlanErrors.building_permit_file !== ''"
                                x-text="projectPlanErrors.building_permit_file"
                                x-cloak
                            ></p>
                        </div>
                    </div>

                    <div class="dd-permit-group">
                        <div class="dd-permit-subrow">
                            <div class="ui-field">
                                <label for="pp_occupancy_permit_number" class="ui-field-label">Occupancy Permit Number</label>
                                <x-ui.input
                                    id="pp_occupancy_permit_number"
                                    name="project_plan[occupancy_permit_number]"
                                    type="text"
                                    placeholder="OP-2025-XXXX"
                                    :value="$formState['project_plan']['occupancy_permit_number']"
                                    :disabled="$readOnlyDnd"
                                    x-model="projectPlan.occupancy_permit_number"
                                    x-on:input="onProjectPlanFieldChange('occupancy_permit_number', projectPlan.occupancy_permit_number)"
                                />
                            </div>

                            <div class="ui-field">
                                <label for="pp_occupancy_permit_date" class="ui-field-label">Date</label>
                                <x-ui.input
                                    id="pp_occupancy_permit_date"
                                    name="project_plan[occupancy_permit_date]"
                                    type="date"
                                    :value="$formState['project_plan']['occupancy_permit_date']"
                                    :disabled="$readOnlyDnd"
                                    x-model="projectPlan.occupancy_permit_date"
                                    x-on:input="onProjectPlanFieldChange('occupancy_permit_date', projectPlan.occupancy_permit_date)"
                                />
                            </div>
                        </div>

                        <div class="ui-field">
                            <span class="ui-field-label">Occupancy Permit File</span>
                            <x-ui.file-dropzone
                                id="pp_occupancy_permit_file_input"
                                title="Occupancy Permit"
                                model="projectPlan.occupancy_permit_file"
                                accept=".pdf,.png,.jpg,.jpeg"
                                formats="PDF, PNG or JPEG"
                                :compact="true"
                                :readonly="$readOnlyDnd"
                                on-change="onProjectPlanFileSelected('occupancy_permit_file', $event)"
                                on-remove="clearProjectPlanFile('occupancy_permit_file', 'pp_occupancy_permit_file_input')"
                            >
                                <x-slot:icon>
                                    <x-icons.file-text width="20" height="20" />
                                </x-slot:icon>
                            </x-ui.file-dropzone>
                        </div>
                    </div>
                </div>
            </div>

            <div class="dd-disciplines-grid">
                @foreach ($engineeringDisciplines as $disciplineKey => $discipline)
                    <div class="dd-discipline-card">
                        @unless ($readOnlyDnd)
                            <label
                                class="dd-dropzone is-compact dd-discipline-dropzone"
                                for="pp_discipline_{{ $disciplineKey }}_file"
                                :class="{ 'has-file': Boolean(projectPlan.disciplines.{{ $disciplineKey }}.plan_file) }"
                            >
                                <input
                                    id="pp_discipline_{{ $disciplineKey }}_file"
                                    type="file"
                                    class="dd-dropzone-input"
                                    accept=".pdf,.dwg,.dxf,.png,.jpg,.jpeg"
                                    aria-labelledby="pp_discipline_{{ $disciplineKey }}_title"
                                    aria-describedby="pp_discipline_{{ $disciplineKey }}_hint"
                                    @change="onDisciplineFileSelected('{{ $disciplineKey }}', $event)"
                                >
                                <span class="dd-dropzone-icon" aria-hidden="true">
                                    <span x-show="!projectPlan.disciplines.{{ $disciplineKey }}.plan_file">
                                        @if ($discipline['icon'] === 'wrench')
                                            <x-icons.wrench width="20" height="20" />
                                        @elseif ($discipline['icon'] === 'zap')
                                            <x-icons.zap width="20" height="20" />
                                        @elseif ($discipline['icon'] === 'landmark')
                                            <x-icons.landmark width="20" height="20" />
                                        @elseif ($discipline['icon'] === 'droplets')
                                            <x-icons.droplets width="20" height="20" />
                                        @else
                                            <x-icons.cpu width="20" height="20" />
                                        @endif
                                    </span>
                                    <span x-show="Boolean(projectPlan.disciplines.{{ $disciplineKey }}.plan_file)" x-cloak>
                                        <x-icons.circle-check width="20" height="20" />
                                    </span>
                                </span>

                                <span id="pp_discipline_{{ $disciplineKey }}_title" class="dd-dropzone-title">{{ $discipline['label'] }}</span>
                                <span
                                    id="pp_discipline_{{ $disciplineKey }}_hint"
                                    class="dd-dropzone-sub"
                                    x-text="projectPlan.disciplines.{{ $disciplineKey }}.plan_file ? 'Change plan' : 'Drop or choose plan'"
                                >Drop or choose plan</span>
                            </label>
                        @else
                            <div class="dd-dropzone-file-row is-compact" x-show="!Boolean(projectPlan.disciplines.{{ $disciplineKey }}.plan_file)">
                                <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                                    <x-icons.file-text width="14" height="14" />
                                    <span>{{ $discipline['label'] }} — Not uploaded yet</span>
                                </span>
                            </div>
                        @endunless

                        <div
                            class="dd-dropzone-file-row is-compact"
                            x-show="Boolean(projectPlan.disciplines.{{ $disciplineKey }}.plan_file)"
                            x-cloak
                        >
                            <button
                                type="button"
                                class="dd-dropzone-file-trigger"
                                aria-label="View uploaded {{ $discipline['label'] }} plan"
                                @click="openUploadedFileModal('pp_discipline_{{ $disciplineKey }}_file', projectPlan.disciplines.{{ $disciplineKey }}.plan_file, @js($discipline['label']))"
                            >
                                <x-icons.paperclip width="14" height="14" />
                                <span
                                    class="dd-dropzone-filename"
                                    x-text="projectPlan.disciplines.{{ $disciplineKey }}.plan_file"
                                    :title="projectPlan.disciplines.{{ $disciplineKey }}.plan_file"
                                ></span>
                            </button>
                            @unless ($readOnlyDnd)
                                <button
                                    type="button"
                                    class="dd-dropzone-remove"
                                    aria-label="Remove {{ $discipline['label'] }} plan"
                                    @click="clearDisciplineFile('{{ $disciplineKey }}', 'pp_discipline_{{ $disciplineKey }}_file')"
                                >
                                    Remove
                                </button>
                            @endunless
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Gateway Acceptance & Certificate of Completion (SPEC-001) --}}
            <div class="dd-part-box">
                <div class="ui-field dd-acceptance-field">
                    <div
                        id="pp_gateway_acceptance_status"
                        class="dd-acceptance-row"
                        role="radiogroup"
                        aria-labelledby="pp_gateway_acceptance_label"
                        aria-describedby="pp_gateway_acceptance_status-error"
                    >
                        <span id="pp_gateway_acceptance_label" class="dd-acceptance-question">Accepted by Gateway?</span>

                        <div class="dd-choice-group">
                            <label
                                class="dd-choice-pill"
                                :class="{ 'is-selected is-yes': projectPlan.gateway_acceptance_status === 'accepted' }"
                            >
                                <input
                                    type="radio"
                                    name="project_plan[gateway_acceptance_status]"
                                    value="accepted"
                                    class="dd-choice-input"
                                    @disabled($readOnlyDnd)
                                    x-model="projectPlan.gateway_acceptance_status"
                                    @change="onProjectPlanFieldChange('gateway_acceptance_status', 'accepted')"
                                >
                                <span>Yes</span>
                            </label>

                            <label
                                class="dd-choice-pill"
                                :class="{ 'is-selected is-no': projectPlan.gateway_acceptance_status === 'pending' }"
                            >
                                <input
                                    type="radio"
                                    name="project_plan[gateway_acceptance_status]"
                                    value="pending"
                                    class="dd-choice-input"
                                    @disabled($readOnlyDnd)
                                    x-model="projectPlan.gateway_acceptance_status"
                                    @change="onProjectPlanFieldChange('gateway_acceptance_status', 'pending')"
                                >
                                <span>No</span>
                            </label>
                        </div>
                    </div>

                    <p
                        id="pp_gateway_acceptance_status-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.gateway_acceptance_status !== ''"
                        x-text="projectPlanErrors.gateway_acceptance_status"
                        x-cloak
                    ></p>
                </div>

                <div class="ui-field dd-coc-field">
                    <span class="ui-field-label">Certificate of Completion</span>
                    <x-ui.file-dropzone
                        id="pp_certificate_of_completion_input"
                        title="{{ $readOnlyDnd ? 'Certificate of Completion' : 'Upload Certificate of Completion' }}"
                        model="projectPlan.certificate_of_completion_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        on-change="onProjectPlanFileSelected('certificate_of_completion_file', $event)"
                        on-remove="clearProjectPlanFile('certificate_of_completion_file', 'pp_certificate_of_completion_input')"
                    />
                    <p
                        id="pp_certificate_of_completion_file-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.certificate_of_completion_file !== ''"
                        x-text="projectPlanErrors.certificate_of_completion_file"
                        x-cloak
                    ></p>
                </div>
            </div>
        </section>
    </div>

</x-ui.panel>
