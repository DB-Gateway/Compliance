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
        <span x-show="getStepStatus('project-plan-billing') === 'completed'" x-cloak>
            <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
        </span>
        <span x-show="getStepStatus('project-plan-billing') === 'incomplete'" x-cloak>
            <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
        </span>
        <span x-show="getStepStatus('project-plan-billing') === 'active' || getStepStatus('project-plan-billing') === 'pending'">
            <x-ui.badge variant="neutral" size="sm" :dot="true">Not Started</x-ui.badge>
        </span>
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
        <details class="text-sm" x-show="remainingProjectPlanMilestones.length" x-cloak>
            <summary class="cursor-pointer font-semibold">Remaining project plan requirements</summary>
            <ul class="mt-1 list-disc space-y-1 pl-5">
                <template x-for="milestone in remainingProjectPlanMilestones" :key="milestone">
                    <li x-text="milestone"></li>
                </template>
            </ul>
        </details>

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
                    <label for="pp_project_status" class="ui-field-label">
                        <span>Project Status</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.select
                        id="pp_project_status"
                        name="project_plan[project_status]"
                        x-model="projectPlan.project_status"
                        x-on:change="onProjectPlanFieldChange('project_status', projectPlan.project_status)"
                        x-bind:aria-invalid="projectPlanErrors.project_status ? 'true' : null"
                        aria-describedby="pp_project_status-error"
                        required
                    >
                        <option value="">Select project status</option>
                        @foreach ($projectStatusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($formState['project_plan']['project_status'] === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <p
                        id="pp_project_status-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.project_status !== ''"
                        x-text="projectPlanErrors.project_status"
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
                        x-model="projectPlan.start_date"
                        x-on:input="onProjectPlanFieldChange('start_date', projectPlan.start_date)"
                    />
                </div>

                <div class="ui-field">
                    <label for="pp_target_completion_date" class="ui-field-label">Target Turnover Date</label>
                    <x-ui.input
                        id="pp_target_completion_date"
                        name="project_plan[target_completion_date]"
                        type="date"
                        :value="$formState['project_plan']['target_completion_date']"
                        x-model="projectPlan.target_completion_date"
                        x-on:input="onProjectPlanFieldChange('target_completion_date', projectPlan.target_completion_date)"
                        x-bind:aria-invalid="projectPlanErrors.target_completion_date ? 'true' : null"
                        aria-describedby="pp_target_completion_date-error"
                    />
                    <p
                        id="pp_target_completion_date-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.target_completion_date !== ''"
                        x-text="projectPlanErrors.target_completion_date"
                        x-cloak
                    ></p>
                </div>
            </div>
        </section>

        {{-- 2. SITE INSPECTION & ARCHITECTURAL PLANS --}}
        <section class="dd-part" aria-labelledby="pp-inspection-arch-heading">
            <div class="dd-part-head">
                <h3 id="pp-inspection-arch-heading" class="dd-part-title">2. Site Inspection &amp; Architectural Plans</h3>
            </div>

            <div class="dd-part-grid-2">
                <div class="dd-part-box">
                    <div class="ui-field">
                        <label for="pp_ocular_inspection_status" class="ui-field-label">Ocular Inspection Status</label>
                        <x-ui.select
                            id="pp_ocular_inspection_status"
                            name="project_plan[ocular_inspection_status]"
                            x-model="projectPlan.ocular_inspection_status"
                            x-on:change="onProjectPlanFieldChange('ocular_inspection_status', projectPlan.ocular_inspection_status)"
                        >
                            <option value="">Select inspection status</option>
                            @foreach ($ocularInspectionOptions as $value => $label)
                                <option value="{{ $value }}" @selected($formState['project_plan']['ocular_inspection_status'] === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </x-ui.select>
                    </div>

                    <div class="ui-field">
                        <span class="ui-field-label">Inspection Report Upload</span>
                        <x-ui.file-dropzone
                            id="pp_ocular_inspection_report_input"
                            title="Drop Ocular Inspection Report"
                            model="projectPlan.ocular_inspection_report_file"
                            accept=".pdf,.png,.jpg,.jpeg"
                            formats="PDF, PNG or JPEG"
                        />
                    </div>
                </div>

                <div class="dd-part-box">
                    <div class="ui-field">
                        <label for="pp_architectural_approval_status" class="ui-field-label">Architectural Design Approval</label>
                        <x-ui.select
                            id="pp_architectural_approval_status"
                            name="project_plan[architectural_approval_status]"
                            x-model="projectPlan.architectural_approval_status"
                            x-on:change="onProjectPlanFieldChange('architectural_approval_status', projectPlan.architectural_approval_status)"
                        >
                            <option value="">Select approval status</option>
                            @foreach ($architecturalApprovalOptions as $value => $label)
                                <option value="{{ $value }}" @selected($formState['project_plan']['architectural_approval_status'] === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </x-ui.select>
                    </div>

                    <div class="ui-field">
                        <span class="ui-field-label">Final Architectural Blueprint</span>
                        <x-ui.file-dropzone
                            id="pp_final_architectural_plan_input"
                            title="Drop Final CAD / Blueprint Package"
                            model="projectPlan.final_architectural_plan_file"
                            accept=".pdf,.dwg,.dxf,.zip,.png,.jpg,.jpeg"
                            formats="PDF, DWG, DXF, ZIP, PNG or JPEG"
                        />
                    </div>
                </div>
            </div>
        </section>

        {{-- 3. GENERAL CONTRACTORS & BIDDING --}}
        <section class="dd-part" aria-labelledby="pp-contractors-heading">
            <div class="dd-part-head">
                <h3 id="pp-contractors-heading" class="dd-part-title">3. General Contractors &amp; Bidding</h3>
                <button
                    type="button"
                    class="dd-inline-action-link"
                    @click="addContractor()"
                >
                    <x-icons.plus width="14" height="14" />
                    <span>Add Contractor</span>
                </button>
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
                                    x-model="contractor.name"
                                    @input="onProjectPlanFieldChange('contractors', contractor.name)"
                                >
                            </div>

                            <div class="ui-field">
                                <label :for="'pp_contractor_awarded_' + index" class="ui-field-label">Awarded Winning Bid?</label>
                                <select
                                    :id="'pp_contractor_awarded_' + index"
                                    class="ui-select"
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
                                    x-model="contractor.award_reason"
                                    @input="onProjectPlanFieldChange('contractors', contractor.award_reason)"
                                >
                            </div>
                        </div>

                        <div class="dd-contractor-meta-row">
                            <div class="dd-contractor-uploads">
                                <div class="ui-field">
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
                                        <button
                                            type="button"
                                            class="dd-dropzone-remove"
                                            aria-label="Remove Bid Proposal"
                                            @click="clearContractorFile(index, 'proposal_file', 'pp_contractor_proposal_' + index)"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>

                                <div class="ui-field">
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
                                        <button
                                            type="button"
                                            class="dd-dropzone-remove"
                                            aria-label="Remove Site Inspection Report"
                                            @click="clearContractorFile(index, 'inspection_report_file', 'pp_contractor_inspection_' + index)"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                class="dd-dropzone-remove"
                                x-show="projectPlan.contractors.length > 1"
                                @click="removeContractor(index)"
                                x-cloak
                            >
                                Remove Contractor
                            </button>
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
                        title="Upload Bid Comparison Sheet"
                        model="projectPlan.bid_comparison_file"
                        accept=".pdf,.xlsx,.xls,.doc,.docx"
                        formats="PDF, Excel or Word"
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
                            <button
                                type="button"
                                class="dd-dropzone-remove"
                                aria-label="Remove {{ $discipline['label'] }} plan"
                                @click="clearDisciplineFile('{{ $disciplineKey }}', 'pp_discipline_{{ $disciplineKey }}_file')"
                            >
                                Remove
                            </button>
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
                        title="Upload Certificate of Completion"
                        model="projectPlan.certificate_of_completion_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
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

    <x-slot:footer>
        <div class="dd-section-footer">
            <x-ui.button
                type="button"
                variant="secondary"
                x-on:click="navigateToStep('lease-details')"
            >
                Back to Lease Details
            </x-ui.button>

            <div class="dd-section-footer-right">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    x-on:click="submitSection('draft', 'project-plan-billing')"
                    x-bind:disabled="isSubmitting"
                >
                    <x-slot:icon><x-icons.save width="15" height="15" /></x-slot:icon>
                    <span>Save as Draft</span>
                </x-ui.button>

                <x-ui.button
                    type="button"
                    variant="primary"
                    x-on:click="submitSection('continue', 'project-plan-billing')"
                    x-bind:disabled="isSubmitting"
                >
                    <span>Save Project Plan</span>
                </x-ui.button>
            </div>
        </div>
    </x-slot:footer>
</x-ui.panel>
