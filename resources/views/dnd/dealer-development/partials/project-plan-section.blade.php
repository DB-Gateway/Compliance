@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
    $ocularInspectionStatus = $formState['project_plan']['ocular_inspection_status'];
    $ocularInspectionYesValue = $ocularInspectionCompleted ? $ocularInspectionStatus : 'completed';
    $inspectionDealerName = trim($formState['dealer_name'] ?? '') ?: 'this dealer';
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

    @unless ($readOnlyDnd)
        <p class="ui-alert ui-alert-info" x-show="requiresNoticeOfAward('project-plan-billing')" x-cloak>
            Upload and confirm both the Business Plan and Notice of Award in Dealer Documents to unlock this section.
        </p>
    @endunless

    <div class="ui-alert ui-alert-warning" role="status" x-show="!requiresNoticeOfAward('project-plan-billing') && propertyTenure !== 'owned' && applicableLeaseEndDate && applicableLeaseEndDate < todayDate" x-cloak>
        The lease has expired. Update or renew the lease before changing project work.
    </div>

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

    @unless ($readOnlyDnd)
        <template x-init="deferSection($el, 'project-plan-billing')" x-if="mountedSections['project-plan-billing']">
    @endunless
    <div class="dd-parts-stack dd-project-layout">
        {{-- 1. SITE OCCULAR & ARCHITECTURAL PLANS --}}
        <div id="pp-site-design" class="dd-parts-stack dd-company-document-list" role="group" aria-label="Site Occular and Architectural Design">
            <section class="dd-part dd-part-flat dd-document-entry" aria-labelledby="pp-site-occular-heading">
                <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                    <h3 class="dd-part-title" id="pp-site-occular-heading">Site Occular</h3>
                </div>
                <div class="dd-part-box">
                    <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable :document-style="! $readOnlyDnd" class="dd-dealer-document-upload" :view-action="! $readOnlyDnd"
                        id="pp_ocular_inspection_report_input"
                        title="Site Occular by Gateway & Architect"
                        model="projectPlan.ocular_inspection_report_file"
                        on-remove="clearProjectPlanFile('ocular_inspection_report_file', 'pp_ocular_inspection_report_input')"
                        :file-error="$readOnlyDnd ? null : 'projectPlanErrors.ocular_inspection_report_file'"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        download-icon-only :download-url="($readOnlyDnd ? '' : 'sectionLocked && ').'uploadedFileRegistry.pp_ocular_inspection_report_input?.url'"
                    >
                        <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                    </x-ui.file-dropzone>
                    <label class="ui-confirmation-row bg-transparent border-0" for="pp_ocular_inspection_completed">
                        <input type="checkbox" id="pp_ocular_inspection_completed" class="rounded border-slate-400"
                            @checked($ocularInspectionCompleted) @disabled($readOnlyDnd)
                            :checked="isOcularInspectionCompleted" :disabled="sectionLocked || !projectPlan.ocular_inspection_report_file"
                            @change="confirmOcularInspection($event.target.checked, @js($ocularInspectionYesValue))">
                        <span>I confirm that the site inspection for <strong x-text="dealerName.trim() || 'this dealer'">{{ $inspectionDealerName }}</strong> is complete.</span>
                    </label>
                </div>
            </section>

            <section class="dd-part dd-part-flat dd-document-entry" aria-labelledby="pp-architectural-design-heading">
                <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                    <h3 class="dd-part-title" id="pp-architectural-design-heading">Architectural Design</h3>
                </div>
                <div class="dd-part-box">
                    <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable :document-style="! $readOnlyDnd" class="dd-dealer-document-upload" :view-action="! $readOnlyDnd"
                        id="pp_final_architectural_plan_input"
                        title="{{ $readOnlyDnd ? 'Architectural Design' : 'Upload Architectural Design' }}"
                        model="projectPlan.final_architectural_plan_file"
                        :register-on-change="false" on-change="onProjectPlanFileSelected('final_architectural_plan_file', $event)"
                        on-remove="clearProjectPlanFile('final_architectural_plan_file', 'pp_final_architectural_plan_input')"
                        accept=".pdf,.dwg,.dxf,.zip,.png,.jpg,.jpeg"
                        formats="PDF, DWG, DXF, ZIP, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        download-icon-only :download-url="($readOnlyDnd ? '' : 'sectionLocked && ').'uploadedFileRegistry.pp_final_architectural_plan_input?.url'"
                        :file-error="$readOnlyDnd ? null : 'projectPlanErrors.final_architectural_plan_file'"
                    >
                        <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                    </x-ui.file-dropzone>
                    <label class="ui-confirmation-row bg-transparent border-0" for="pp_architectural_confirmed">
                        <input type="checkbox" id="pp_architectural_confirmed" class="rounded border-slate-400"
                            @disabled($readOnlyDnd) :disabled="sectionLocked || !projectPlan.final_architectural_plan_file"
                            :checked="isArchitecturalDesignApproved"
                            @change="projectPlan.architectural_approval_status = $event.target.checked ? 'approved' : '';
                                onProjectPlanFieldChange('architectural_approval_status', projectPlan.architectural_approval_status)">
                        <span>I confirm that the architectural design for <strong x-text="dealerName.trim() || 'this dealer'">{{ $inspectionDealerName }}</strong> is final and approved.</span>
                    </label>
                </div>
            </section>
        </div>

        <section id="pp-contractors" class="dd-part dd-part-flat" aria-labelledby="pp-contractors-heading"
            x-data="{ attemptedField: '', attemptedIndex: null,
                get biddingAlert() {
                    return this.attemptedField && !this.sectionLocked
                        ? this.biddingPrerequisite(this.attemptedField, this.attemptedIndex) : ''
                }
            }"
            @focusout="attemptedField = ''">
            <div class="dd-escalation-card dd-selected-subpanel"
                x-data="{ panelSelected: false }" :class="{ 'is-selected': panelSelected }"
                @click="panelSelected = true" @click.outside="panelSelected = false" @focusin="panelSelected = true">
                <div class="dd-escalation-header">
                    <h3 id="pp-contractors-heading" class="dd-part-title">Bidding</h3>
                    @unless ($readOnlyDnd || ($completedView ?? false))
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" class="dd-inline-action-link dd-remove-row-action" x-cloak
                                x-show="!sectionLocked && projectPlan.contractors.length > 1" x-bind:disabled="isSubmitting"
                                :aria-label="'Remove contractor ' + projectPlan.contractors.length" title="Remove last contractor"
                                @click="requestContractorRemoval(projectPlan.contractors.length - 1)">
                                <x-icons.x width="14" height="14" /> Remove
                            </button>
                            <button type="button" class="dd-inline-action-link" x-bind:disabled="sectionLocked" @click="requestAddContractor()">
                                <x-icons.plus width="14" height="14" /> Add Contractor
                            </button>
                        </div>
                    @endunless
                </div>
                <div class="dd-escalation-table-wrap">
                    <table class="dd-escalation-table dd-bidding-table dd-contractors-table" aria-labelledby="pp-contractors-heading">
                        <thead>
                            <tr>
                                @foreach (['Contractor', 'Site Occular Report', 'Bid Proposal', 'Awarded'] as $label)
                                    <th scope="col">{{ $label }}@unless ($readOnlyDnd)
                                            <span class="ui-field-required" aria-hidden="true">*</span>
                                            <span class="sr-only">{{ $label === 'Awarded' ? ' (Select one)' : ' (Required for each contractor)' }}</span>
                                        @endunless</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(contractor, index) in projectPlan.contractors" :key="contractor.rowKey">
                                <tr>
                                    <td data-label="Contractor">
                                        <input type="text" class="ui-input" :id="'pp_contractor_name_' + index"
                                            placeholder="e.g., Alpha Builders"
                                            :aria-label="'Contractor ' + (index + 1)" :value="contractor.name"
                                            :aria-invalid="biddingFieldErrors['pp_contractor_name_' + index] ? 'true' : null"
                                            :aria-describedby="biddingFieldErrors['pp_contractor_name_' + index] ? 'pp_contractor_name_' + index + '-error' : null"
                                            @input="onContractorNameChange(index, $event.target.value)"
                                            @disabled($readOnlyDnd) x-bind:disabled="sectionLocked">
                                        @unless ($readOnlyDnd)
                                            <p class="ui-field-error" role="alert" :id="'pp_contractor_name_' + index + '-error'"
                                                x-show="biddingFieldErrors['pp_contractor_name_' + index]"
                                                x-text="biddingFieldErrors['pp_contractor_name_' + index]" x-cloak></p>
                                        @endunless
                                    </td>
                                    <td data-label="Site Occular Report">
                                        <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                            replaceable
                                            inline-icon-actions small-icon-actions
                                            class="dd-bid-upload"
                                            id="pp_contractor_inspection_"
                                            indexed
                                            title="Site Occular Report" upload-label="Upload File" preview-label="View"
                                            model="contractor.inspection_report_file"
                                            accept=".pdf,.png,.jpg,.jpeg"
                                            formats="PDF, PNG or JPEG"
                                            :compact="true"
                                            :full="false"
                                            :readonly="$readOnlyDnd"
                                            file-error="biddingFieldErrors['pp_contractor_inspection_' + index]"
                                            :register-on-change="false"
                                            on-change="onContractorFileSelected(index, 'inspection_report_file', $event)"
                                            on-remove="clearContractorFile(index, 'inspection_report_file', 'pp_contractor_inspection_' + index)"
                                        >
                                            <x-slot:icon><x-icons.upload width="20" height="20" /></x-slot:icon>
                                        </x-ui.file-dropzone>
                                    </td>
                                    <td data-label="Bid Proposal">
                                        <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                            replaceable
                                            inline-icon-actions small-icon-actions
                                            class="dd-bid-upload"
                                            id="pp_contractor_proposal_"
                                            indexed
                                            title="Bid Proposal" upload-label="Upload File" preview-label="View"
                                            model="contractor.proposal_file"
                                            accept=".pdf,.xlsx,.doc,.docx"
                                            formats="PDF, Excel or Word"
                                            :compact="true"
                                            :full="false"
                                            :readonly="$readOnlyDnd"
                                            file-error="biddingFieldErrors['pp_contractor_proposal_' + index]"
                                            :register-on-change="false"
                                            on-change="onContractorFileSelected(index, 'proposal_file', $event)"
                                            on-remove="clearContractorFile(index, 'proposal_file', 'pp_contractor_proposal_' + index)"
                                        >
                                            <x-slot:icon><x-icons.upload width="20" height="20" /></x-slot:icon>
                                        </x-ui.file-dropzone>
                                    </td>
                                    <td data-label="Awarded" class="relative">
                                        <input type="checkbox" class="rounded border-slate-400" name="project-award" :id="'pp_contractor_award_' + index"
                                            :checked="contractor.awarded === 'yes'"
                                            :aria-label="'Award bid to ' + (contractor.name || 'contractor ' + (index + 1))"
                                            :aria-invalid="biddingFieldErrors.pp_contractor_award_0 ? 'true' : null"
                                            :aria-describedby="biddingFieldErrors.pp_contractor_award_0 ? 'pp_contractor_award_error' : null"
                                            @change="requestContractorAwardChange(index, $event)"
                                            @disabled($readOnlyDnd) x-bind:disabled="sectionLocked || (contractor.awarded !== 'yes' && !canAwardContractor(contractor))">
                                        @unless ($readOnlyDnd)
                                            <button type="button" class="absolute inset-0 w-full" x-cloak
                                                x-show="!sectionLocked && contractor.awarded !== 'yes' && !canAwardContractor(contractor)"
                                                :aria-label="'Show award requirements for ' + (contractor.name || 'contractor ' + (index + 1))"
                                                aria-describedby="pp-bidding-alert"
                                                @click="attemptedIndex = index; attemptedField = 'award'"></button>
                                        @endunless
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                @unless ($readOnlyDnd)
                    <p id="pp_contractor_award_error" class="ui-field-error mt-2 px-4 pb-2" role="alert"
                        x-show="biddingFieldErrors.pp_contractor_award_0" x-text="biddingFieldErrors.pp_contractor_award_0" x-cloak></p>
                @endunless

                <x-ui.validation-banner id="pp-bidding-alert" hidden x-bind:hidden="!biddingAlert">
                    <span x-text="biddingAlert"></span>
                </x-ui.validation-banner>

                @include('dnd.dealer-development.partials.bid-comparison-report')

                <section class="dd-bidding-step dd-part" aria-labelledby="pp-bid-award-heading">
                    <h4 class="dd-part-title" id="pp-bid-award-heading">Project Award</h4>
                    <div class="dd-part-grid-2">
                        <div class="ui-field">
                            <label for="pp_award_name" class="ui-field-label">Contractor Name</label>
                            <input id="pp_award_name" class="ui-input" placeholder="Selected from bidding"
                                :value="awardedContractor?.name || ''" readonly
                                @focus="attemptedField = 'cost'" aria-describedby="pp-bidding-alert">
                        </div>
                        <div class="ui-field">
                            <label for="pp_total_contract_cost" class="ui-field-label">Total Project Cost</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[var(--ui-ink-muted)]" aria-hidden="true">₱</span>
                                <input id="pp_total_contract_cost" class="ui-input pl-8"
                                    :type="sectionLocked ? 'text' : 'number'"
                                    :value="sectionLocked ? projectCostDisplay : (awardedContractor?.total_contract_cost ?? '')" min="0" max="999999999999.99" step="0.01" inputmode="decimal"
                                    aria-describedby="pp_contractors-error pp-bidding-alert" placeholder="0.00"
                                    :readonly="!awardedContractor" @focus="attemptedField = 'cost'"
                                    @if ($readOnlyDnd) disabled @else :disabled="sectionLocked" @endif
                                    @input="awardedContractor.total_contract_cost = $event.target.value; onProjectPlanFieldChange('contractors', $event.target.value)">
                            </div>
                        </div>
                    </div>
                    <p id="pp_contractors-error" class="ui-field-error" role="alert" x-show="projectPlanErrors.contractors"
                        x-text="projectPlanErrors.contractors" x-cloak></p>
                </section>

                <section class="dd-bidding-step dd-part" aria-labelledby="pp-retention-heading">
                    <h4 class="dd-part-title" id="pp-retention-heading">Retention</h4>
                    <div class="dd-part-grid-2">
                        <div class="ui-field">
                            <label class="ui-field-label" for="pp_retention_percentage">Percentage</label>
                            <div class="relative">
                                <input id="pp_retention_percentage" name="project_plan[retention_percentage]"
                                    class="ui-input pr-10" type="number" min="0.01" max="100" step="0.01"
                                    inputmode="decimal" placeholder="0.00" :value="sectionLocked ? retentionPercentageDisplay : projectPlan.retention_percentage"
                                    @if ($readOnlyDnd) disabled @else :disabled="sectionLocked" @endif
                                    @input="projectPlan.retention_percentage = $event.target.value; projectPlanErrors.retention_percentage = ''; onProjectPlanFieldChange('retention_percentage', $event.target.value)"
                                    :aria-invalid="retentionPercentageError || projectPlanErrors.retention_percentage ? 'true' : null"
                                    :readonly="!canStartSoa" @focus="attemptedField = 'percentage'"
                                    aria-describedby="pp_retention_percentage-error pp-bidding-alert">
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[var(--ui-ink-muted)]" aria-hidden="true">%</span>
                            </div>
                            <p id="pp_retention_percentage-error" class="ui-field-error" role="alert" x-cloak
                                x-show="retentionPercentageError || projectPlanErrors.retention_percentage"
                                x-text="retentionPercentageError || projectPlanErrors.retention_percentage"></p>
                        </div>
                        <div class="ui-field">
                            <label class="ui-field-label" for="pp_retention_amount">Retention Amount</label>
                            <input id="pp_retention_amount" class="ui-input ui-readonly" readonly placeholder="₱0.00"
                                @focus="attemptedField = 'amount'" aria-describedby="pp-bidding-alert"
                                :value="retentionAmount === null ? '' : formatSoaCurrency(retentionAmount)">
                        </div>
                    </div>
                </section>
            </div>
        </section>

        {{-- 3. PROJECT TIMELINE & SCOPE --}}
        <section id="pp-timeline" class="dd-part" aria-label="Project Timeline &amp; Scope"
            x-data="{ attemptedTimelineField: '', get timelineAlert() {
                return this.attemptedTimelineField && !this.sectionLocked ? this.timelinePrerequisite(this.attemptedTimelineField) : ''
            } }">
            <div class="dd-project-timeline-grid">
                <div class="ui-field relative">
                    <label for="pp_project_type" class="ui-field-label">
                        <span>Project Type</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.select
                        id="pp_project_type"
                        name="project_plan[project_type]"
                        data-dd-coc-prerequisite
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked || !!timelinePrerequisite('project_type')"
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
                    @unless ($readOnlyDnd)
                        <button type="button" class="absolute inset-0 w-full" x-cloak
                            x-show="!sectionLocked && timelinePrerequisite('project_type')"
                            aria-label="Show requirements for Project Type" aria-describedby="pp-timeline-alert"
                            @click="attemptedTimelineField = 'project_type'" @blur="attemptedTimelineField = ''"></button>
                    @endunless
                </div>

                <div class="ui-field relative">
                    <label for="pp_start_date" class="ui-field-label">Project Start Date</label>
                    <x-ui.dnd-date-input
                        id="pp_start_date"
                        name="project_plan[start_date]"
                        data-dd-coc-prerequisite
                        :value="$formState['project_plan']['start_date']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked || !!timelinePrerequisite('start_date')"
                        model="projectPlan.start_date"
                        x-on:input="onProjectPlanFieldChange('start_date', projectPlan.start_date)"
                    />
                    @unless ($readOnlyDnd)
                        <button type="button" class="absolute inset-0 w-full" x-cloak
                            x-show="!sectionLocked && timelinePrerequisite('start_date')"
                            aria-label="Show requirements for Project Start Date" aria-describedby="pp-timeline-alert"
                            @click="attemptedTimelineField = 'start_date'" @blur="attemptedTimelineField = ''"></button>
                    @endunless
                </div>

                <div class="ui-field relative">
                    <label for="pp_actual_end_date" class="ui-field-label">Project End Date</label>
                    <x-ui.dnd-date-input
                        id="pp_actual_end_date"
                        name="project_plan[actual_end_date]"
                        data-dd-coc-prerequisite
                        :value="$formState['project_plan']['actual_end_date']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked || !!timelinePrerequisite('actual_end_date')"
                        model="projectPlan.actual_end_date"
                        x-bind:min="projectPlan.start_date || null"
                        x-on:input="onProjectPlanFieldChange('actual_end_date', projectPlan.actual_end_date)"
                        x-bind:aria-invalid="projectPlanErrors.actual_end_date ? 'true' : null"
                        aria-describedby="pp_actual_end_date-error"
                    />
                    <p id="pp_actual_end_date-error" class="ui-field-error" role="alert"
                       x-show="projectPlanErrors.actual_end_date" x-text="projectPlanErrors.actual_end_date" x-cloak></p>
                    @unless ($readOnlyDnd)
                        <button type="button" class="absolute inset-0 w-full" x-cloak
                            x-show="!sectionLocked && timelinePrerequisite('actual_end_date')"
                            aria-label="Show requirements for Project End Date" aria-describedby="pp-timeline-alert"
                            @click="attemptedTimelineField = 'actual_end_date'" @blur="attemptedTimelineField = ''"></button>
                    @endunless
                </div>
            </div>
            <x-ui.validation-banner id="pp-timeline-alert" hidden x-bind:hidden="!timelineAlert">
                <span x-text="timelineAlert"></span>
            </x-ui.validation-banner>
            <div class="dd-lease-summary-grid" aria-live="polite">
                <div class="dd-lease-stat is-term">
                    <div class="dd-lease-stat-copy">
                        <span class="dd-lease-stat-label">Project Plan Duration</span>
                        <strong class="dd-lease-stat-value" x-text="projectDuration?.total || '—'">—</strong>
                    </div>
                    <span class="dd-lease-stat-icon" aria-hidden="true">
                        <x-icons.calendar width="22" height="22" />
                    </span>
                </div>

                <div
                    class="dd-lease-stat"
                    :class="projectDuration?.tone || 'is-pending'"
                >
                    <div class="dd-lease-stat-copy">
                        <span class="dd-lease-stat-label" x-text="projectDuration?.label || 'Actual Project Duration'">Actual Project Duration</span>
                        <strong class="dd-lease-stat-value" x-text="projectDuration?.elapsed || '—'">—</strong>
                    </div>
                    <span class="dd-lease-stat-icon" aria-hidden="true">
                        <x-icons.hourglass width="22" height="22" />
                    </span>
                </div>
            </div>
        </section>


        {{-- 4. GOVERNMENT PERMITS & ENGINEERING DISCIPLINES --}}
        <section id="pp-permits-disciplines" class="dd-part dd-part-flat gap-6" aria-label="Permits, billing and construction plans">
            @foreach (['building' => 'Building Permit', 'occupancy' => 'Occupancy Permit'] as $permit => $permitLabel)
                @php
                    $numberField = $permit.'_permit_number';
                    $dateField = $permit.'_permit_date';
                    $fileField = $permit.'_permit_file';
                    $fileModel = 'projectPlan.'.$fileField;
                    $fileInputId = 'pp_'.$fileField.'_input';
                    $savedFile = $formState['project_plan'][$fileField];
                    $permitStarted = "projectPermitStarted('{$permit}')";
                @endphp
                <div class="dd-part-box dd-permit-group dd-project-permit" role="group"
                    :class="{ 'is-readonly': sectionLocked || @js($readOnlyDnd) }"
                    aria-labelledby="pp_{{ $permit }}_permit_heading">
                    <h4 class="dd-part-title" id="pp_{{ $permit }}_permit_heading">{{ $permitLabel }}</h4>
                    <div class="dd-permit-subrow">
                        <div class="ui-field">
                            <label for="pp_{{ $numberField }}" class="ui-field-label">Permit Number
                                @unless ($readOnlyDnd)
                                    <span class="ui-field-required" x-show="{{ $permitStarted }}" x-cloak aria-hidden="true">*</span>
                                @endunless
                            </label>
                            <x-ui.input
                                :id="'pp_'.$numberField"
                                :name="'project_plan['.$numberField.']'"
                                type="text"
                                :placeholder="$permit === 'building' ? 'e.g., BP-2026-001' : 'e.g., OP-2026-001'"
                                :value="$formState['project_plan'][$numberField]"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                                :x-model="'projectPlan.'.$numberField"
                                x-on:input="onProjectPlanFieldChange('{{ $numberField }}', projectPlan.{{ $numberField }})"
                                x-bind:aria-invalid="projectPlanErrors.{{ $numberField }} ? 'true' : null"
                                x-bind:aria-required="{{ $permitStarted }} ? 'true' : null"
                                aria-describedby="pp_{{ $numberField }}-error"
                            />
                            <p id="pp_{{ $numberField }}-error" class="ui-field-error" role="alert"
                                x-show="projectPlanErrors.{{ $numberField }}"
                                x-text="projectPlanErrors.{{ $numberField }}" x-cloak></p>
                        </div>

                        @if ($permit === 'building')
                        <div class="ui-field" :class="deadlineTone(projectPlan.building_permit_date)">
                            <label for="pp_{{ $dateField }}" class="ui-field-label">Validity Date
                                @unless ($readOnlyDnd)
                                    <span class="ui-field-required" x-show="{{ $permitStarted }}" x-cloak aria-hidden="true">*</span>
                                @endunless
                            </label>
                            <x-ui.dnd-date-input
                                :id="'pp_'.$dateField"
                                :name="'project_plan['.$dateField.']'"
                                :value="$formState['project_plan'][$dateField]"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                                :model="'projectPlan.'.$dateField"
                                x-on:input="onProjectPlanFieldChange('{{ $dateField }}', projectPlan.{{ $dateField }})"
                                x-bind:aria-invalid="projectPlanErrors.{{ $dateField }} ? 'true' : null"
                                x-bind:aria-required="{{ $permitStarted }} ? 'true' : null"
                                aria-describedby="pp_{{ $dateField }}-error"
                            />
                            <span x-data="{ get expiry() { return this.describeDateRangeValidity(this.projectPlan.{{ $dateField }}, this.projectPlan.{{ $dateField }}, true) } }"
                                class="dd-deadline-note" :data-state="expiry.state" x-cloak
                                x-show="['expiring', 'expired'].includes(expiry.state)" x-text="expiry.label"></span>
                            <p id="pp_{{ $dateField }}-error" class="ui-field-error" role="alert"
                                x-show="projectPlanErrors.{{ $dateField }}"
                                x-text="projectPlanErrors.{{ $dateField }}" x-cloak></p>
                        </div>
                        @endif

                        <div class="ui-field min-w-0">
                            <span class="ui-field-label">Permit File
                                @unless ($readOnlyDnd)
                                    <span class="ui-field-required" x-show="{{ $permitStarted }}" x-cloak aria-hidden="true">*</span>
                                @endunless
                            </span>
                            @if (! $readOnlyDnd || filled($savedFile))
                                <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                    replaceable inline-icon-actions small-icon-actions class="dd-project-upload"
                                    :id="$fileInputId"
                                    :title="$readOnlyDnd ? $permitLabel : 'Upload '.$permitLabel"
                                    upload-label="Upload File" preview-label="View"
                                    :model="$fileModel"
                                    accept=".pdf,.png,.jpg,.jpeg"
                                    formats="PDF, PNG or JPEG"
                                    :compact="true" :full="false" :readonly="$readOnlyDnd"
                                    :file-error="'projectPlanErrors.'.$fileField"
                                    :on-change="'onProjectPlanFileSelected('.\Illuminate\Support\Js::from($fileField).', $event)'"
                                    :on-remove="'clearProjectPlanFile('.\Illuminate\Support\Js::from($fileField).', '.\Illuminate\Support\Js::from($fileInputId).')'"
                                />
                            @endif
                        </div>
                    </div>
                </div>
                @if ($permit === 'building')
                    @include('dnd.dealer-development.partials.project-soas')
                @endif
            @endforeach

            <div class="dd-part-box dd-permit-group" role="group" aria-labelledby="pp-construction-plans-heading">
                <h4 class="dd-part-title" id="pp-construction-plans-heading">Construction Plans</h4>
                <div class="dd-construction-plans">
                    @foreach ($engineeringDisciplines as $disciplineKey => $discipline)
                        @php
                            $planLabel = $discipline['label'].' Plan';
                            $planModel = 'projectPlan.disciplines.'.$disciplineKey.'.plan_file';
                            $savedPlan = data_get($formState, 'project_plan.disciplines.'.$disciplineKey.'.plan_file', '');
                        @endphp
                        @if ($completedView ?? false)
                            <div class="dd-document-entry dd-completed-plan">
                                <x-ui.file-dropzone confirm-removal locked-when="sectionLocked"
                                    replaceable document-style view-action download-icon-only download-when-locked
                                    class="dd-dealer-document-upload"
                                    :id="'pp_discipline_'.$disciplineKey.'_file'"
                                    :title="$planLabel" :model="$planModel"
                                    accept=".pdf,.dwg,.dxf,.png,.jpg,.jpeg" formats="PDF, DWG, DXF, PNG or JPEG"
                                    :compact="true" :full="false">
                                    <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                                </x-ui.file-dropzone>
                            </div>
                        @else
                        <div class="dd-discipline-card">
                            <div class="dd-construction-plan-details">
                                <x-dynamic-component :component="'icons.'.$discipline['icon']" width="18" height="18" aria-hidden="true" />
                                <div class="min-w-0">
                                    <p class="ui-field-label">{{ $planLabel }}</p>
                                    <p class="ui-field-hint" x-text="{{ $planModel }} ? uploadedFileDate('pp_discipline_{{ $disciplineKey }}_file') : 'No file uploaded'">{{ $savedPlan ? 'Upload date unavailable' : 'No file uploaded' }}</p>
                                </div>
                            </div>
                            @if (! $readOnlyDnd || filled($savedPlan))
                                <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                                    replaceable inline-icon-actions small-icon-actions class="dd-project-upload"
                                    :id="'pp_discipline_'.$disciplineKey.'_file'"
                                    :title="$readOnlyDnd ? $planLabel : 'Upload '.$planLabel"
                                    upload-label="Upload File" preview-label="View"
                                    :model="$planModel"
                                    accept=".pdf,.dwg,.dxf,.png,.jpg,.jpeg"
                                    formats="PDF, DWG, DXF, PNG or JPEG"
                                    :compact="true" :full="false" :readonly="$readOnlyDnd"
                                    on-change="onDisciplineFileSelected('{{ $disciplineKey }}', $event)"
                                    on-remove="clearDisciplineFile('{{ $disciplineKey }}', 'pp_discipline_{{ $disciplineKey }}_file')"
                                />
                            @endif
                        </div>
                        @endif
                    @endforeach
                </div>
                <p class="ui-field-error" role="alert" x-show="projectPlanErrors.engineering_plans"
                    x-text="projectPlanErrors.engineering_plans" x-cloak></p>
            </div>

            {{-- Turnover & Certificate of Completion --}}
            <div id="pp-turnover" class="dd-part-box dd-part-flat dd-document-entry">
                <div class="ui-field">
                    <label for="pp_turnover_date" class="ui-field-label">Project Turnover Date</label>
                    <x-ui.dnd-date-input
                        id="pp_turnover_date"
                        name="project_plan[turnover_date]"
                        :value="$formState['project_plan']['turnover_date']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked || !canSetProjectTurnoverDate"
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
                </div>

                <div x-data="{ attemptedPunchListResolution: false }">
                    <div class="dd-part-box dd-dispatch-bar dd-tinted-question dd-tinted-question-neutral">
                        <div class="dd-dispatch-label">
                            <strong id="pp_punch_list_question">Are all punch-list items resolved?</strong>
                        </div>
                        <div class="dd-dispatch-controls" role="radiogroup" aria-labelledby="pp_punch_list_question">
                            @foreach ([1 => 'Yes', 0 => 'No'] as $value => $label)
                                <span class="relative inline-flex">
                                    <label class="dd-choice-pill">
                                        <input type="radio" id="{{ $value ? 'pp_punch_list_resolved' : 'pp_punch_list_unresolved' }}"
                                            name="project_plan[punch_list_resolved]" value="{{ $value }}" class="dd-choice-input"
                                            @checked($formState['project_plan']['punch_list_resolved'] === (bool) $value)
                                            @disabled($readOnlyDnd)
                                            x-bind:disabled="sectionLocked{{ $value ? ' || !canResolvePunchList' : '' }}"
                                            :checked="projectPlan.punch_list_resolved === {{ $value ? 'true' : 'false' }}"
                                            @change="setPunchListResolved({{ $value ? 'true' : 'false' }})"
                                            :aria-invalid="projectPlanErrors.punch_list_resolved ? 'true' : null"
                                            aria-describedby="pp_punch_list_resolved-error">
                                        <span>{{ $label }}</span>
                                    </label>
                                    @if ($value && ! $readOnlyDnd)
                                        <button type="button" class="absolute inset-0 w-full rounded-full" x-cloak
                                            x-show="!sectionLocked && !canResolvePunchList"
                                            aria-label="Show requirements for selecting Yes" aria-describedby="pp-punch-list-alert"
                                            @click="attemptedPunchListResolution = true" @blur="attemptedPunchListResolution = false"></button>
                                    @endif
                                </span>
                            @endforeach
                        </div>
                    </div>
                    @unless ($readOnlyDnd)
                        <x-ui.validation-banner id="pp-punch-list-alert" class="mt-2" hidden
                            x-bind:hidden="!attemptedPunchListResolution || sectionLocked || canResolvePunchList">
                            Complete Bidding and SOA, then enter the Project Turnover Date to select Yes.
                        </x-ui.validation-banner>
                    @endunless
                    <p id="pp_punch_list_resolved-error" class="ui-field-error" role="alert"
                        x-show="projectPlanErrors.punch_list_resolved" x-text="projectPlanErrors.punch_list_resolved" x-cloak></p>
                </div>

                <section class="dd-part dd-part-flat dd-document-entry" aria-labelledby="pp-coc-heading">
                    <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                        <h4 id="pp-coc-heading" class="dd-part-title">Certificate of Completion</h4>
                    </div>
                    @unless ($readOnlyDnd)
                        @include('dnd.dealer-development.partials.locked-document-field', [
                            'visibleWhen' => '!canUploadCompletionCertificate',
                            'lockTitle' => 'Certificate of Completion',
                            'label' => 'Upload Locked',
                            'lockDescription' => 'Complete the project dates, ocular inspection, bidding and award, Building and Occupancy Permits, and applicable construction plans. Confirm that the punch list is resolved.',
                        ])
                    @endunless
                    <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked || !canUploadCompletionCertificate'"
                        :register-on-change="false"
                        replaceable :document-style="! $readOnlyDnd" :view-action="! $readOnlyDnd" class="dd-dealer-document-upload"
                        id="pp_certificate_of_completion_input"
                        x-show="{{ $readOnlyDnd ? 'true' : 'canUploadCompletionCertificate || Boolean(projectPlan.certificate_of_completion_file)' }}" x-cloak
                        title="{{ $readOnlyDnd ? 'Certificate of Completion' : 'Upload Certificate of Completion' }}"
                        model="projectPlan.certificate_of_completion_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        on-change="onProjectPlanFileSelected('certificate_of_completion_file', $event)"
                        on-remove="clearProjectPlanFile('certificate_of_completion_file', 'pp_certificate_of_completion_input')"
                        download-icon-only :download-url="($readOnlyDnd ? '' : '(sectionLocked || !canUploadCompletionCertificate) && ').'uploadedFileRegistry.pp_certificate_of_completion_input?.url'"
                    >
                        <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                    </x-ui.file-dropzone>
                    <p
                        id="pp_certificate_of_completion_file-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="projectPlanErrors.certificate_of_completion_file !== ''"
                        x-text="projectPlanErrors.certificate_of_completion_file"
                        x-cloak
                    ></p>
                </section>
            </div>
        </section>
    </div>

    @unless ($readOnlyDnd)
        </template>
        @unless ($dealerClosed)
            @include('dnd.dealer-development.partials.section-actions', ['section' => 'project-plan-billing'])
        @endunless
    @endunless
</x-ui.panel>
