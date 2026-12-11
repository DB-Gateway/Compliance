@php($savedComparisonReport = $formState['project_plan']['bid_comparison_file'] ?? '')
<section id="pp-bid-comparison" class="dd-bidding-step dd-part" aria-labelledby="pp-bid-comparison-heading">
    <div class="dd-discipline-card">
        <div class="min-w-0">
            <h4 id="pp-bid-comparison-heading" class="dd-part-title">Bid Comparison Report</h4>
            <p class="ui-field-hint truncate" x-text="projectPlan.bid_comparison_file || 'No file uploaded'"
                :title="projectPlan.bid_comparison_file || null">{{ $savedComparisonReport ?: 'No file uploaded' }}</p>
        </div>

        @if (! $readOnlyDnd || filled($savedComparisonReport))
            <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                replaceable inline-icon-actions class="dd-project-upload"
                id="pp_bid_comparison_input"
                title="{{ $readOnlyDnd ? 'Bid Comparison Report' : 'Upload Bid Comparison Report' }}"
                upload-label="Upload File" preview-label="View file"
                model="projectPlan.bid_comparison_file"
                accept=".pdf,.xls,.xlsx,.doc,.docx" formats="PDF, Excel or Word"
                :compact="true" :full="false" :readonly="$readOnlyDnd"
                file-error="projectPlanErrors.bid_comparison_file"
                on-change="onProjectPlanFileSelected('bid_comparison_file', $event)"
                on-remove="clearProjectPlanFile('bid_comparison_file', 'pp_bid_comparison_input')"
            />
        @endif
    </div>

    <div x-show="projectPlan.contractors.some(contractor => contractor.bid_comparison_file)" x-cloak>
        <h5 class="dd-escalation-title mb-2">Previous Contractor Comparisons</h5>
        <div>
            <template x-for="(contractor, index) in projectPlan.contractors" :key="contractor.rowKey">
                <div class="dd-discipline-card" x-show="contractor.bid_comparison_file">
                    <span class="ui-field-label" x-text="contractor.name || 'Contractor ' + (index + 1)"></span>
                    <x-ui.file-dropzone
                        readonly replaceable class="dd-project-upload"
                        id="pp_contractor_comparison_" indexed
                        title="Contractor Comparison" preview-label="View file"
                        model="contractor.bid_comparison_file"
                        accept=".pdf,.xls,.xlsx,.doc,.docx" formats="PDF, Excel or Word"
                        :compact="true" :full="false"
                        on-preview="openUploadedFileModal('pp_contractor_comparison_' + index, contractor.bid_comparison_file, contractor.name || 'Contractor Comparison')"
                    />
                </div>
            </template>
        </div>
    </div>
</section>
