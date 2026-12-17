@php($savedComparisonReport = $formState['project_plan']['bid_comparison_file'] ?? '')
<section id="pp-bid-comparison" class="dd-bidding-step dd-part" aria-labelledby="pp-bid-comparison-heading">
    <div class="dd-part dd-part-flat dd-document-entry">
        <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
            <h4 id="pp-bid-comparison-heading" class="dd-part-title">Bid Comparison Report</h4>
        </div>

        @if (! $readOnlyDnd || filled($savedComparisonReport))
            @unless ($readOnlyDnd)
                @include('dnd.dealer-development.partials.locked-document-field', [
                    'visibleWhen' => 'projectPlan.contractors.length < 2 && !projectPlan.bid_comparison_file',
                    'lockTitle' => 'Bid Comparison Report',
                    'label' => 'Not required for one contractor',
                    'lockDescription' => 'You can award a single complete bid without a comparison.',
                ])
                @include('dnd.dealer-development.partials.locked-document-field', [
                    'visibleWhen' => 'projectPlan.contractors.length >= 2 && !canUploadBidComparison && !projectPlan.bid_comparison_file',
                    'lockTitle' => 'Bid Comparison Report',
                    'label' => 'Upload Locked',
                    'lockDescription' => 'Complete the name, Site Occular Report and Bid Proposal for at least two contractors.',
                ])
            @endunless
            <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked || !canUploadBidComparison'"
                replaceable :document-style="! $readOnlyDnd" :view-action="! $readOnlyDnd" class="dd-dealer-document-upload"
                id="pp_bid_comparison_input"
                x-show="{{ $readOnlyDnd ? 'true' : 'canUploadBidComparison || Boolean(projectPlan.bid_comparison_file)' }}" x-cloak
                title="Bid Comparison Report"
                document-title-expression="projectPlan.contractors.length > 1 && !projectPlan.bid_comparison_file ? 'Bid Comparison Report (Required)' : 'Bid Comparison Report'"
                model="projectPlan.bid_comparison_file"
                accept=".pdf,.xls,.xlsx,.doc,.docx" formats="PDF, Excel or Word"
                :readonly="$readOnlyDnd"
                download-icon-only :download-url="($readOnlyDnd ? '' : '(sectionLocked || !canUploadBidComparison) && ').'uploadedFileRegistry.pp_bid_comparison_input?.url'"
                file-error="projectPlanErrors.bid_comparison_file || biddingFieldErrors.pp_bid_comparison_input"
                :register-on-change="false"
                on-change="onProjectPlanFileSelected('bid_comparison_file', $event)"
                on-remove="clearProjectPlanFile('bid_comparison_file', 'pp_bid_comparison_input')"
            >
                <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
            </x-ui.file-dropzone>
        @else
            <p class="ui-field-hint">No file uploaded</p>
        @endif
    </div>

    <div x-show="projectPlan.contractors.some(contractor => contractor.bid_comparison_file)" x-cloak>
        <h5 class="dd-escalation-title mb-2">Previous Contractor Comparisons</h5>
        <div class="grid gap-3">
            <template x-for="(contractor, index) in projectPlan.contractors" :key="contractor.rowKey">
                <div class="dd-part dd-part-flat dd-document-entry" x-show="contractor.bid_comparison_file">
                    <span class="ui-field-label" x-text="contractor.name || 'Contractor ' + (index + 1)"></span>
                    <x-ui.file-dropzone confirm-removal
                        readonly replaceable class="dd-dealer-document-upload"
                        id="pp_contractor_comparison_" indexed
                        title="Contractor Comparison"
                        model="contractor.bid_comparison_file"
                        accept=".pdf,.xls,.xlsx,.doc,.docx" formats="PDF, Excel or Word"
                        on-preview="openUploadedFileModal('pp_contractor_comparison_' + index, contractor.bid_comparison_file, contractor.name || 'Contractor Comparison')"
                        download-icon-only download-url="uploadedFileRegistry['pp_contractor_comparison_' + index]?.url"
                    >
                        <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
                    </x-ui.file-dropzone>
                </div>
            </template>
        </div>
    </div>
</section>
