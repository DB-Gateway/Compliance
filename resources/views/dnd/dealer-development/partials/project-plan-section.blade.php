@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
    $ocularInspectionStatus = $formState['project_plan']['ocular_inspection_status'];
    $ocularInspectionYesValue = $ocularInspectionCompleted ? $ocularInspectionStatus : 'completed';
    $architecturalApprovalStatus = $formState['project_plan']['architectural_approval_status'];
@endphp

<x-ui.panel :variant="$sectionPanelVariant ?? 'default'"
    id="section-project-plan-billing"
    data-dd-section="project-plan-billing"
    @focusin.capture="activateUnfinishedSection('project-plan-billing', $event)" @pointerdown.capture="activateUnfinishedSection('project-plan-billing', $event)"
                    x-data="{ get sectionLocked() { return this.isSectionLocked('project-plan-billing') } }"
    :disclosure="$readOnlyDnd ? 'project-plan-billing' : null"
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
        <div @class(['pl-permit-panel-badges' => ! $readOnlyDnd])>
            <span x-show="isProjectPlanOverdue" x-cloak>
                <x-ui.badge variant="danger" size="sm" :dot="true">Overdue</x-ui.badge>
            </span>
            @include('dnd.dealer-development.partials.section-status', ['complete' => 'isProjectPlanComplete', 'started' => 'hasProjectPlanActivity'])
        </div>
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
        <section id="pp-timeline" class="dd-part" aria-label="Project Timeline &amp; Scope">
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
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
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
                    <x-ui.dnd-date-input
                        id="pp_start_date"
                        name="project_plan[start_date]"
                        :value="$formState['project_plan']['start_date']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        model="projectPlan.start_date"
                        x-on:input="onProjectPlanFieldChange('start_date', projectPlan.start_date)"
                    />
                </div>

                <div class="ui-field">
                    <label for="pp_actual_end_date" class="ui-field-label">Project End Date</label>
                    <x-ui.dnd-date-input
                        id="pp_actual_end_date"
                        name="project_plan[actual_end_date]"
                        :value="$formState['project_plan']['actual_end_date']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        model="projectPlan.actual_end_date"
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
                    <x-ui.dnd-date-input
                        id="pp_turnover_date"
                        name="project_plan[turnover_date]"
                        :value="$formState['project_plan']['turnover_date']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        model="projectPlan.turnover_date"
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
                            value="1" @checked($formState['project_plan']['punch_list_resolved']) @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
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
        <section class="dd-part" aria-label="Site Occular and Architectural Design">
            <div class="dd-part-grid-2">
                <div class="dd-part-box">
                    <h3 class="dd-part-title">Site Occular</h3>
                    <div class="ui-field dd-project-plan-choice-field">
                        <div class="dd-acceptance-row" role="radiogroup" aria-labelledby="pp_ocular_inspection_label">
                            <span id="pp_ocular_inspection_label" class="dd-acceptance-question">Is Site Occular by Gateway and Architect Completed?</span>

                            <div class="dd-choice-group">
                                @foreach ([$ocularInspectionYesValue => 'Yes', 'pending' => 'No'] as $value => $label)
                                    <label @class(['dd-choice-pill', 'is-yes' => $label === 'Yes'])>
                                        <input
                                            type="radio"
                                            name="project_plan[ocular_inspection_status]"
                                            value="{{ $value }}"
                                            class="dd-choice-input"
                                            @checked($ocularInspectionStatus === $value)
                                            @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
                                            x-model="projectPlan.ocular_inspection_status"
                                            @change="onProjectPlanFieldChange('ocular_inspection_status', $event.target.value)"
                                        >
                                        <span class="dd-ocular-check" aria-hidden="true"><x-icons.check width="14" height="14" /></span>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="ui-field">
                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                            replaceable
                            id="pp_ocular_inspection_report_input"
                            title="Site Occular by Gateway & Architect"
                            model="projectPlan.ocular_inspection_report_file"
                            accept=".pdf,.png,.jpg,.jpeg"
                            formats="PDF, PNG or JPEG"
                            :readonly="$readOnlyDnd"
                        />
                    </div>
                </div>

                <div class="dd-part-box">
                    <h3 class="dd-part-title">Architectural Design</h3>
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
                                            @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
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
                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                            replaceable
                            id="pp_final_architectural_plan_input"
                            title="{{ $readOnlyDnd ? 'Architectural Design' : 'Upload Architectural Design' }}"
                            model="projectPlan.final_architectural_plan_file"
                            accept=".pdf,.dwg,.dxf,.zip,.png,.jpg,.jpeg"
                            formats="PDF, DWG, DXF, ZIP, PNG or JPEG"
                            :readonly="$readOnlyDnd"
                        />
                    </div>
                </div>
            </div>
        </section>

        <section id="pp-contractors" class="dd-part dd-part-flat" aria-labelledby="pp-contractors-heading">
            <div class="dd-escalation-card">
                <div class="dd-escalation-header">
                    <h3 id="pp-contractors-heading" class="dd-part-title">Contractors and Bidding</h3>
                    @unless ($readOnlyDnd)
                        <button type="button" class="dd-inline-action-link" x-bind:disabled="sectionLocked" @click="addContractor()">
                            <x-icons.plus width="14" height="14" /> Add Contractor
                        </button>
                    @endunless
                </div>
                <div class="dd-escalation-table-wrap">
                    <table class="dd-escalation-table dd-bidding-table dd-contractors-table" aria-labelledby="pp-contractors-heading">
                        <thead>
                            <tr>
                                <th scope="col">Contractor</th>
                                <th scope="col">Site Occular Report</th>
                                <th scope="col">Bid Proposal</th>
                                <th scope="col">Bid Comparison</th>
                                <th scope="col">Awarded</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(contractor, index) in projectPlan.contractors" :key="contractor.rowKey">
                                <tr>
                                    <td data-label="Contractor">
                                        <div class="flex min-w-0 items-center gap-1">
                                            <input type="text" class="ui-input" :id="'pp_contractor_name_' + index"
                                                placeholder="e.g., Alpha Builders"
                                                :aria-label="'Contractor ' + (index + 1)" x-model="contractor.name"
                                                @input="onProjectPlanFieldChange('contractors', contractor.name)" @disabled($readOnlyDnd) x-bind:disabled="sectionLocked">
                                            @unless ($readOnlyDnd)
                                                <button type="button" class="dd-dropzone-remove" x-show="projectPlan.contractors.length > 1"
                                                    :aria-label="'Remove contractor ' + (index + 1)" x-bind:disabled="sectionLocked || isSubmitting" @click="removeContractor(index)">
                                                    <x-icons.x width="14" height="14" />
                                                </button>
                                            @endunless
                                        </div>
                                    </td>
                                    <td data-label="Site Occular Report">
                                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                            replaceable
                                            inline-icon-actions
                                            class="dd-bid-upload"
                                            id="pp_contractor_inspection_"
                                            indexed
                                            title="Site Occular Report"
                                            model="contractor.inspection_report_file"
                                            accept=".pdf,.png,.jpg,.jpeg"
                                            formats="PDF, PNG or JPEG"
                                            :compact="true"
                                            :full="false"
                                            :readonly="$readOnlyDnd"
                                            on-change="onContractorFileSelected(index, 'inspection_report_file', $event)"
                                            on-remove="clearContractorFile(index, 'inspection_report_file', 'pp_contractor_inspection_' + index)"
                                        >
                                            <x-slot:icon><x-icons.upload width="20" height="20" /></x-slot:icon>
                                        </x-ui.file-dropzone>
                                    </td>
                                    <td data-label="Bid Proposal">
                                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                            replaceable
                                            inline-icon-actions
                                            class="dd-bid-upload"
                                            id="pp_contractor_proposal_"
                                            indexed
                                            title="Bid Proposal"
                                            model="contractor.proposal_file"
                                            accept=".pdf,.xlsx,.doc,.docx"
                                            formats="PDF, Excel or Word"
                                            :compact="true"
                                            :full="false"
                                            :readonly="$readOnlyDnd"
                                            on-change="onContractorFileSelected(index, 'proposal_file', $event)"
                                            on-remove="clearContractorFile(index, 'proposal_file', 'pp_contractor_proposal_' + index)"
                                        >
                                            <x-slot:icon><x-icons.upload width="20" height="20" /></x-slot:icon>
                                        </x-ui.file-dropzone>
                                    </td>
                                    <td data-label="Bid Comparison">
                                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                            replaceable
                                            inline-icon-actions
                                            class="dd-bid-upload"
                                            id="pp_contractor_comparison_"
                                            indexed
                                            title="Bid Comparison"
                                            model="contractor.bid_comparison_file"
                                            accept=".pdf,.xls,.xlsx,.doc,.docx"
                                            formats="PDF, Excel or Word"
                                            :compact="true"
                                            :full="false"
                                            :readonly="$readOnlyDnd"
                                            on-change="onContractorFileSelected(index, 'bid_comparison_file', $event)"
                                            on-remove="clearContractorFile(index, 'bid_comparison_file', 'pp_contractor_comparison_' + index)"
                                        >
                                            <x-slot:icon><x-icons.upload width="20" height="20" /></x-slot:icon>
                                        </x-ui.file-dropzone>
                                    </td>
                                    <td data-label="Awarded">
                                        <input type="checkbox" :checked="contractor.awarded === 'yes'"
                                            :aria-label="'Award bid to ' + (contractor.name || 'contractor ' + (index + 1))"
                                            @change="contractor.awarded = $event.target.checked ? 'yes' : 'no'; onContractorAwardChange(index)"
                                            @disabled($readOnlyDnd) x-bind:disabled="sectionLocked">
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="dd-escalation-card">
                <div class="dd-escalation-header"><h4 class="dd-escalation-title">Bid Award</h4></div>
                <div class="dd-part-grid-2 p-4">
                    <div class="ui-field">
                        <label for="pp_award_name" class="ui-field-label">Contractor Name</label>
                        <input id="pp_award_name" class="ui-input" placeholder="Awarded contractor’s name"
                            :value="awardedContractor?.name || ''" readonly>
                    </div>
                    <div class="ui-field">
                        <label for="pp_award_reason" class="ui-field-label">Reason for Award</label>
                        <input id="pp_award_reason" class="ui-input" :value="awardedContractor?.award_reason || ''"
                            placeholder="e.g., Lowest price"
                            @if ($readOnlyDnd) disabled @else :disabled="sectionLocked || !awardedContractor" @endif
                            @input="awardedContractor.award_reason = $event.target.value; onProjectPlanFieldChange('contractors', $event.target.value)">
                    </div>
                </div>
            </div>
            <p id="pp_contractors-error" class="ui-field-error" role="alert" x-show="projectPlanErrors.contractors"
                x-text="projectPlanErrors.contractors" x-cloak></p>

            @if (filled($formState['project_plan']['bid_comparison_file'] ?? null))
                <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'" replaceable readonly id="pp_bid_comparison_input" title="Bid Comparison Sheet"
                    model="projectPlan.bid_comparison_file" accept=".pdf,.xlsx,.xls,.doc,.docx" formats="PDF, Excel or Word" />
            @endif
        </section>

        @include('dnd.dealer-development.partials.project-soas')

        {{-- 4. GOVERNMENT PERMITS & ENGINEERING DISCIPLINES --}}
        <section id="pp-permits-disciplines" class="dd-part dd-part-flat gap-6" aria-label="Government Permits &amp; Engineering Disciplines">
            <div class="dd-part-grid-2">
                <div class="dd-part-box">
                    <h4 class="dd-part-title">Building Permit</h4>
                    <div class="dd-permit-subrow">
                        <div class="ui-field">
                            <label for="pp_building_permit_number" class="ui-field-label">Building Permit Number</label>
                            <x-ui.input
                                id="pp_building_permit_number"
                                name="project_plan[building_permit_number]"
                                type="text"
                                placeholder="BP-2025-XXXX"
                                :value="$formState['project_plan']['building_permit_number']"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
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
                            <label for="pp_building_permit_date" class="ui-field-label">Validity Date</label>
                            <x-ui.dnd-date-input
                                id="pp_building_permit_date"
                                name="project_plan[building_permit_date]"
                                :value="$formState['project_plan']['building_permit_date']"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                                model="projectPlan.building_permit_date"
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
                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                            replaceable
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

                <div class="dd-part-box">
                    <h4 class="dd-part-title">Occupancy Permit</h4>
                    <div class="dd-permit-subrow">
                        <div class="ui-field">
                            <label for="pp_occupancy_permit_number" class="ui-field-label">Occupancy Permit No.</label>
                            <x-ui.input
                                id="pp_occupancy_permit_number"
                                name="project_plan[occupancy_permit_number]"
                                type="text"
                                placeholder="OP-2025-XXXX"
                                :value="$formState['project_plan']['occupancy_permit_number']"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                                x-model="projectPlan.occupancy_permit_number"
                                x-on:input="onProjectPlanFieldChange('occupancy_permit_number', projectPlan.occupancy_permit_number)"
                            />
                        </div>

                        <div class="ui-field">
                            <label for="pp_occupancy_permit_date" class="ui-field-label">Validity Date</label>
                            <x-ui.dnd-date-input
                                id="pp_occupancy_permit_date"
                                name="project_plan[occupancy_permit_date]"
                                :value="$formState['project_plan']['occupancy_permit_date']"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                                model="projectPlan.occupancy_permit_date"
                                x-on:input="onProjectPlanFieldChange('occupancy_permit_date', projectPlan.occupancy_permit_date)"
                            />
                        </div>
                    </div>

                    <div class="ui-field">
                        <span class="ui-field-label">Occupancy Permit File</span>
                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                            replaceable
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

            <div class="dd-disciplines-grid">
                @foreach ($engineeringDisciplines as $disciplineKey => $discipline)
                    <div class="dd-discipline-card">
                        <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                            replaceable
                            inline-icon-actions
                            :id="'pp_discipline_'.$disciplineKey.'_file'"
                            :title="$discipline['label']"
                            :model="'projectPlan.disciplines.'.$disciplineKey.'.plan_file'"
                            accept=".pdf,.dwg,.dxf,.png,.jpg,.jpeg"
                            formats="PDF, DWG, DXF, PNG or JPEG"
                            subtitle="Drop or choose plan"
                            :compact="true"
                            :full="false"
                            :readonly="$readOnlyDnd"
                            on-change="onDisciplineFileSelected('{{ $disciplineKey }}', $event)"
                            on-remove="clearDisciplineFile('{{ $disciplineKey }}', 'pp_discipline_{{ $disciplineKey }}_file')"
                        >
                            <x-slot:icon><x-dynamic-component :component="'icons.'.$discipline['icon']" width="20" height="20" /></x-slot:icon>
                        </x-ui.file-dropzone>
                    </div>
                @endforeach
            </div>
            <p class="ui-field-error" role="alert" x-show="projectPlanErrors.engineering_plans !== ''" x-text="projectPlanErrors.engineering_plans" x-cloak></p>

            {{-- Gateway Acceptance & Certificate of Completion (SPEC-001) --}}
            <div class="dd-part-box">
                <div class="dd-acceptance-row dd-tinted-question" role="radiogroup" aria-labelledby="pp_gateway_acceptance_label">
                    <span id="pp_gateway_acceptance_label" class="dd-acceptance-question">Accepted by Gateway?</span>

                    <div class="dd-choice-group">
                        @foreach (['accepted' => 'Yes', 'pending' => 'No'] as $value => $label)
                            <label class="dd-choice-pill {{ $value === 'accepted' ? 'is-yes' : 'is-no' }}"
                                :class="{ 'is-selected': projectPlan.gateway_acceptance_status === @js($value) }">
                                <input
                                    type="radio"
                                    name="project_plan[gateway_acceptance_status]"
                                    value="{{ $value }}"
                                    class="dd-choice-input"
                                    @checked($formState['project_plan']['gateway_acceptance_status'] === $value)
                                    @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
                                    x-model="projectPlan.gateway_acceptance_status"
                                    @change="onGatewayAcceptanceChange($event.target.value)"
                                >
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="ui-field dd-coc-field">
                    <span class="ui-field-label">Certificate of Completion</span>
                    @unless ($readOnlyDnd)
                        <div class="dd-dropzone dd-dropzone-locked w-full" x-show="!isGatewayAccepted" x-cloak aria-disabled="true">
                            <span class="dd-dropzone-icon" aria-hidden="true"><x-icons.lock-keyhole width="20" height="20" /></span>
                            <span class="dd-dropzone-title">Upload locked</span>
                            <span class="dd-dropzone-sub">Select Yes to unlock the upload.</span>
                        </div>
                        <fieldset class="min-w-0 w-full" x-show="isGatewayAccepted" x-bind:disabled="!isGatewayAccepted" x-cloak
                            aria-label="Certificate of Completion upload" @disabled($formState['project_plan']['gateway_acceptance_status'] !== 'accepted')>
                    @endunless
                    <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable
                        id="pp_certificate_of_completion_input"
                        title="{{ $readOnlyDnd ? 'Certificate of Completion' : 'Upload Certificate of Completion' }}"
                        model="projectPlan.certificate_of_completion_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        on-change="onProjectPlanFileSelected('certificate_of_completion_file', $event)"
                        on-remove="clearProjectPlanFile('certificate_of_completion_file', 'pp_certificate_of_completion_input')"
                    />
                    @unless ($readOnlyDnd)
                        </fieldset>
                    @endunless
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

    @unless ($readOnlyDnd)
        @include('dnd.dealer-development.partials.section-actions', ['section' => 'project-plan-billing'])
    @endunless
</x-ui.panel>
