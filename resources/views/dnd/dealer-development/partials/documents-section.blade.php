@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
    $supportingUploadErrors = $errors->getBag('uploadSupportingDocuments');
@endphp

<x-ui.panel :variant="$sectionPanelVariant ?? 'default'"
    id="section-documents"
    data-dd-section="documents"
    @focusin.capture="activateUnfinishedSection('documents', $event)" @pointerdown.capture="activateUnfinishedSection('documents', $event)"
                    x-data="{ get sectionLocked() { return this.isSectionLocked('documents') } }"
    :disclosure="$readOnlyDnd ? 'documents' : null"
    :initially-open="$readOnlyDnd"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('documents')"
    :title="$readOnlyDnd ? 'Documents' : 'Dealer Documents'"
    title-id="documents-heading"
>
    <x-slot:icon>
        <x-icons.file-text width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <div @class(['pl-permit-panel-badges' => ! $readOnlyDnd])>
            @include('dnd.dealer-development.partials.section-status', ['complete' => 'isDocumentsComplete', 'started' => 'hasDocumentsActivity'])
        </div>
    </x-slot:actions>

    <div @class(['dd-parts-stack' => $readOnlyDnd, 'dd-document-list' => ! $readOnlyDnd])>
        <section @class(['dd-part dd-part-flat' => $readOnlyDnd, 'dd-document-row dd-approval-document-row' => ! $readOnlyDnd]) aria-labelledby="part-a-business-plan">
            <div @class(['dd-part-head' => $readOnlyDnd, 'dd-document-heading' => ! $readOnlyDnd])>
                <h3 id="part-a-business-plan" class="dd-part-title">{{ $readOnlyDnd ? 'Part A. Business Plan' : 'Business Plan' }}</h3>
                @unless ($readOnlyDnd)<p class="dd-document-detail">Final business plan</p>@endunless
            </div>

            <div class="dd-part-box">
                @if ($readOnlyDnd)
                    <div class="dd-part-grid-2">
                        <div class="ui-field">
                            <label for="bp_status" class="ui-field-label">
                                <span>Business Plan status</span>
                            </label>
                            <x-ui.select
                                id="bp_status"
                                disabled
                                x-model="documents.business_plan.status"
                            >
                                <option value="">Select status</option>
                                <option value="submitted">Submitted</option>
                                <option value="revise">Revise</option>
                                <option value="approved">Approved</option>
                            </x-ui.select>
                        </div>

                        <div class="ui-field">
                            <label for="bp_date" class="ui-field-label">Date &amp; Time</label>
                            <p id="bp_date" class="dd-auto-date" aria-live="polite">
                                <span x-show="statusDateDisplay('business_plan')" x-text="statusDateDisplay('business_plan')" x-cloak></span>
                                <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('business_plan')">Not recorded</em>
                            </p>
                        </div>
                    </div>
                @endif

                <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                    replaceable
                    class="dd-dealer-document-upload" :document-row="! $readOnlyDnd"
                    id="bp_final_file_input"
                    :file-error="$readOnlyDnd ? null : 'documentFileErrors.bp_final_file_input'"
                    title="Final Business Plan"
                    model="documents.business_plan.final_plan_file"
                    accept=".pdf,.ppt,.pptx,.xlsx,.doc,.docx"
                    formats="{{ $readOnlyDnd ? 'PDF, PowerPoint, Excel or Word' : 'PDF, PowerPoint, XLSX or Word up to 10 MB' }}"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('business_plan', 'final_plan_file', $event)"
                    on-remove="clearDocumentFile('business_plan', 'final_plan_file', 'bp_final_file_input')"
                />
                @unless ($readOnlyDnd)
                    <label class="dd-radio-label dd-document-confirmation" for="bp_confirmed">
                        <input type="checkbox" id="bp_confirmed" data-dd-document-confirmation
                            :checked="isBusinessPlanApproved" :disabled="sectionLocked || !documents.business_plan.final_plan_file"
                            @change="confirmDocument('business_plan', $event.target.checked)">
                        <span>I confirm that the Business Plan is final and approved.</span>
                    </label>
                @endunless
            </div>
        </section>

        <section @class(['dd-part dd-part-flat' => $readOnlyDnd, 'dd-document-row dd-approval-document-row' => ! $readOnlyDnd]) aria-labelledby="part-b-notice-of-award">
            <div @class(['dd-part-head' => $readOnlyDnd, 'dd-document-heading' => ! $readOnlyDnd])>
                <h3 id="part-b-notice-of-award" class="dd-part-title">{{ $readOnlyDnd ? 'Part B. Notice of Award' : 'Notice of Award' }}</h3>
                @unless ($readOnlyDnd)<p class="dd-document-detail">Issued by the distributor</p>@endunless
            </div>

            <div class="dd-part-box">
                @if ($readOnlyDnd)
                    <div class="dd-part-grid-2">
                        <div class="ui-field">
                            <label for="noa_status" class="ui-field-label">Notice of Award status</label>
                            <x-ui.select
                                id="noa_status"
                                disabled
                                x-model="documents.notice_of_award.status"
                            >
                                <option value="pending">Pending</option>
                                <option value="signed_and_notarized">Signed and Notarized</option>
                            </x-ui.select>
                        </div>

                        <div class="ui-field">
                            <label for="noa_date" class="ui-field-label">Date &amp; Time</label>
                            <p id="noa_date" class="dd-auto-date" aria-live="polite">
                                <span x-show="statusDateDisplay('notice_of_award')" x-text="statusDateDisplay('notice_of_award')" x-cloak></span>
                                <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('notice_of_award')">Not recorded</em>
                            </p>
                        </div>
                    </div>
                @endif

                @unless ($readOnlyDnd)
                    <div class="dd-document-control" x-show="!isNoticeOfAwardUnlocked" x-cloak aria-disabled="true">
                        <x-icons.file-text class="dd-document-icon" width="20" height="20" />
                        <div class="dd-document-control-copy">
                            <span class="dd-document-name">Upload locked</span>
                            <span class="dd-document-detail">Upload and confirm the approved Business Plan to unlock this upload.</span>
                        </div>
                    </div>
                    <fieldset class="min-w-0 w-full" x-show="isNoticeOfAwardUnlocked" x-bind:disabled="!isNoticeOfAwardUnlocked" x-cloak
                        aria-label="Notice of Award upload" @disabled(($formState['documents']['business_plan']['status'] ?? '') !== 'approved' || blank($formState['documents']['business_plan']['final_plan_file'] ?? null))>
                @endunless
                    <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable
                        class="dd-dealer-document-upload" :document-row="! $readOnlyDnd"
                        id="noa_award_file_input"
                        :file-error="$readOnlyDnd ? null : 'documentFileErrors.noa_award_file_input'"
                        title="{{ $readOnlyDnd ? 'Notice of Award' : 'Upload Notice of Award' }}"
                        model="documents.notice_of_award.award_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="{{ $readOnlyDnd ? 'PDF, PNG or JPEG' : 'PDF, PNG or JPEG up to 10 MB' }}"
                        :readonly="$readOnlyDnd"
                        on-change="onDocumentFileSelected('notice_of_award', 'award_file', $event)"
                        on-remove="clearDocumentFile('notice_of_award', 'award_file', 'noa_award_file_input')"
                    />
                @unless ($readOnlyDnd)
                    </fieldset>
                    <label class="dd-radio-label dd-document-confirmation" for="noa_confirmed">
                        <input type="checkbox" id="noa_confirmed" data-dd-document-confirmation
                            :checked="isNoticeOfAwardComplete" :disabled="sectionLocked || !isNoticeOfAwardUnlocked || !documents.notice_of_award.award_file"
                            @change="confirmDocument('notice_of_award', $event.target.checked)">
                        <span>I confirm that the Notice of Award is signed and notarized.</span>
                    </label>
                @endunless
            </div>
        </section>

        @unless ($readOnlyDnd)
            <p class="dd-document-rule ui-field-hint" x-show="!areRemainingDocumentsUnlocked" x-cloak>
                Upload and confirm the Notice of Award to unlock the remaining documents.
            </p>
        @endunless

        <section @class(['dd-part dd-part-flat' => $readOnlyDnd, 'dd-document-row' => ! $readOnlyDnd]) aria-labelledby="part-c-secretary-certificate">
            <div @class(['dd-part-head' => $readOnlyDnd, 'dd-document-heading' => ! $readOnlyDnd])>
                <h3 id="part-c-secretary-certificate" class="dd-part-title">{{ $readOnlyDnd ? 'Part C. Secretary Certificate' : 'Secretary Certificate or Board Resolution' }}</h3>
                @unless ($readOnlyDnd)<p class="dd-document-detail">Signed and notarized</p>@endunless
            </div>

            <div class="dd-part-box">
                @if ($readOnlyDnd)
                    <div class="dd-part-grid-2">
                        <div class="ui-field">
                            <label for="sc_status" class="ui-field-label">Status</label>
                            <x-ui.select
                                id="sc_status"
                                disabled
                                x-model="documents.secretary_certificate.notarization_status"
                            >
                                <option value="pending_notarization" selected>Pending</option>
                                <option value="notarized">Signed and Notarized</option>
                            </x-ui.select>
                        </div>

                        <div class="ui-field">
                            <label for="sc_date" class="ui-field-label">Date &amp; Time</label>
                            <p id="sc_date" class="dd-auto-date" aria-live="polite">
                                <span x-show="statusDateDisplay('secretary_certificate')" x-text="statusDateDisplay('secretary_certificate')" x-cloak></span>
                                <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('secretary_certificate')">Not recorded</em>
                            </p>
                        </div>
                    </div>
                @endif

                <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked || !areRemainingDocumentsUnlocked'"
                    replaceable
                    class="dd-dealer-document-upload" :document-row="! $readOnlyDnd"
                    id="sc_notarized_file_input"
                    :file-error="$readOnlyDnd ? null : 'documentFileErrors.sc_notarized_file_input'"
                    title="{{ $readOnlyDnd ? 'Secretary Certificate' : 'Upload Secretary Certificate or Board Resolution' }}"
                    model="documents.secretary_certificate.notarized_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG up to 10 MB"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('secretary_certificate', 'notarized_file', $event)"
                    on-remove="clearDocumentFile('secretary_certificate', 'notarized_file', 'sc_notarized_file_input')"
                />
            </div>
        </section>

        @if ($readOnlyDnd)
            @include('dnd.dealer-development.partials.supporting-company-files')
        @else
            @include('dnd.dealer-development.partials.company-documents')

            <section class="dd-part dd-part-flat dd-section-anchor dd-document-rule" aria-labelledby="part-e-dispatch-heading"
                id="part-e-dispatch" tabindex="-1">
                <div class="dd-part-head">
                    <h3 id="part-e-dispatch-heading" class="dd-part-title">Requirement Submission to Distributor</h3>
                </div>

                <fieldset :disabled="!areRemainingDocumentsUnlocked">
                    @include('dnd.dealer-development.partials.corporate-dispatch')
                </fieldset>
            </section>
        @endif

        <section @class(['dd-part dd-part-flat' => $readOnlyDnd, 'dd-document-row' => ! $readOnlyDnd]) aria-labelledby="part-e-dealer-agreement">
            <div @class(['dd-part-head' => $readOnlyDnd, 'dd-document-heading' => ! $readOnlyDnd])>
                <h3 id="part-e-dealer-agreement" class="dd-part-title">{{ $readOnlyDnd ? 'Part E. Dealer Agreement' : 'Dealer Agreement' }}</h3>
                @unless ($readOnlyDnd)<p class="dd-document-detail">Executed agreement</p>@endunless
            </div>

            <div class="dd-part-box">
                @if ($readOnlyDnd)
                    <div class="dd-part-grid-2">
                        <div class="ui-field">
                            <label for="da_status" class="ui-field-label">Agreement Status</label>
                            <x-ui.select
                                id="da_status"
                                disabled
                                x-model="documents.dealer_agreement.status"
                            >
                                <option value="pending">Pending</option>
                                <option value="executed">Signed &amp; notarized</option>
                            </x-ui.select>
                        </div>

                        <div class="ui-field">
                            <label for="da_date" class="ui-field-label">Date &amp; Time</label>
                            <p id="da_date" class="dd-auto-date" aria-live="polite">
                                <span x-show="statusDateDisplay('dealer_agreement')" x-text="statusDateDisplay('dealer_agreement')" x-cloak></span>
                                <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('dealer_agreement')">Not recorded</em>
                            </p>
                        </div>
                    </div>
                @endif

                <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked || !areRemainingDocumentsUnlocked'"
                    replaceable
                    class="dd-dealer-document-upload" :document-row="! $readOnlyDnd"
                    id="da_executed_file_input"
                    :file-error="$readOnlyDnd ? null : 'documentFileErrors.da_executed_file_input'"
                    title="{{ $readOnlyDnd ? 'Executed Dealer Agreement' : 'Upload Executed Dealer Agreement' }}"
                    model="documents.dealer_agreement.executed_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="{{ $readOnlyDnd ? 'PDF, PNG or JPEG' : 'PDF, PNG or JPEG up to 10 MB' }}"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('dealer_agreement', 'executed_file', $event)"
                    on-remove="clearDocumentFile('dealer_agreement', 'executed_file', 'da_executed_file_input')"
                />
            </div>
        </section>
    </div>

    @unless ($readOnlyDnd)
        @include('dnd.dealer-development.partials.section-actions', ['section' => 'documents'])
    @endunless
</x-ui.panel>
