@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
    $supportingUploadErrors = $errors->getBag('uploadSupportingDocuments');
    $confirmationDealerName = trim($formState['dealer_name'] ?? '') ?: 'this dealer';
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
            @unless ($readOnlyDnd || $dealerClosed)
                <button type="button" class="dd-inline-action-link" x-ref="addAdditionalDocumentButton" aria-haspopup="dialog" aria-controls="addDealerDocumentDialog" x-show="!readOnlyDnd"
                    x-bind:disabled="isSubmitting && !autosaveRequest" @click="openAdditionalDocumentDialog()">
                    <x-icons.plus width="13" height="13" />
                    Add Document
                </button>
                @if ($isSystemAdministrator ?? false)
                    <button type="button" class="dd-inline-action-link dd-remove-facility-option" aria-haspopup="dialog" aria-controls="removeDealerDocumentDialog" x-show="!readOnlyDnd"
                        disabled x-bind:disabled="(isSubmitting && !autosaveRequest) || !additionalDocumentRemovalUrl || !documents.additional_documents.length"
                        @click="openAdditionalDocumentRemovalDialog()">
                        <x-icons.circle-minus width="13" height="13" />
                        Remove Document
                    </button>
                @endif
            @endunless
            @include('dnd.dealer-development.partials.section-status', ['complete' => 'isDocumentsComplete', 'started' => 'hasDocumentsActivity'])
        </div>
    </x-slot:actions>

    @if (!empty($overdueDepartments))
        <p class="dd-deadline-note" data-state="expired" x-show="isNoticeOfAwardComplete && isBusinessPlanApproved" x-cloak>
            Overdue document requests from {{ implode(' and ', $overdueDepartments) }}
        </p>
    @endif

    <div class="dd-parts-stack">
        <section @class(['dd-part dd-part-flat', 'dd-document-entry' => ! $readOnlyDnd]) aria-labelledby="part-a-business-plan">
            <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                <h3 id="part-a-business-plan" class="dd-part-title">{{ $readOnlyDnd ? 'Part A. Business Plan' : 'Business Plan' }}</h3>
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

                <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                    replaceable :document-style="! $readOnlyDnd"
                    class="dd-dealer-document-upload" :view-action="! $readOnlyDnd" download-icon-only :download-when-locked="! $readOnlyDnd"
                    id="bp_final_file_input"
                    :file-error="$readOnlyDnd ? null : 'documentFileErrors.bp_final_file_input'"
                    title="Business Plan"
                    model="documents.business_plan.final_plan_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG up to 10 MB"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('business_plan', 'final_plan_file', $event)"
                    on-remove="clearDocumentFile('business_plan', 'final_plan_file', 'bp_final_file_input')"
                >
                    @unless ($readOnlyDnd)
                        <x-slot:icon><x-icons.file-text /></x-slot:icon>
                    @endunless
                </x-ui.file-dropzone>
                @unless ($readOnlyDnd)
                    <div class="ui-confirmation-row bg-transparent border-0">
                        <input type="checkbox" id="bp_confirmed" class="rounded border-slate-400" data-dd-document-confirmation
                            aria-labelledby="bp-confirmation-text"
                            :checked="isBusinessPlanApproved" :disabled="sectionLocked || !documents.business_plan.final_plan_file"
                            @change="requestDocumentConfirmationChange('business_plan', $event)">
                        <span id="bp-confirmation-text">I confirm that the Business Plan for <strong x-text="dealerName.trim() || 'this dealer'">{{ $confirmationDealerName }}</strong> is final and approved.</span>
                    </div>
                @endunless
            </div>
        </section>

        <section @class(['dd-part dd-part-flat', 'dd-document-entry' => ! $readOnlyDnd]) aria-labelledby="part-b-notice-of-award">
            <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                <h3 id="part-b-notice-of-award" class="dd-part-title">{{ $readOnlyDnd ? 'Part B. Notice of Award' : 'Notice of Award' }}</h3>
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
                    @include('dnd.dealer-development.partials.locked-document-field', [
                        'visibleWhen' => '!isNoticeOfAwardUnlocked',
                        'lockTitle' => 'Notice of Award',
                        'label' => 'Upload Locked',
                    ])
                    <fieldset class="min-w-0 w-full" x-show="isNoticeOfAwardUnlocked" x-bind:disabled="!isNoticeOfAwardUnlocked" x-cloak
                        aria-label="Notice of Award upload" @disabled(($formState['documents']['business_plan']['status'] ?? '') !== 'approved' || blank($formState['documents']['business_plan']['final_plan_file'] ?? null))>
                @endunless
                    <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable :document-style="! $readOnlyDnd"
                        class="dd-dealer-document-upload" :view-action="! $readOnlyDnd" download-icon-only :download-when-locked="! $readOnlyDnd"
                        id="noa_award_file_input"
                        :file-error="$readOnlyDnd ? null : 'documentFileErrors.noa_award_file_input'"
                        title="{{ $readOnlyDnd ? 'Notice of Award' : 'Upload Notice of Award' }}"
                        model="documents.notice_of_award.award_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="{{ $readOnlyDnd ? 'PDF, PNG or JPEG' : 'PDF, PNG or JPEG up to 10 MB' }}"
                        :readonly="$readOnlyDnd"
                        on-change="onDocumentFileSelected('notice_of_award', 'award_file', $event)"
                        on-remove="clearDocumentFile('notice_of_award', 'award_file', 'noa_award_file_input')"
                    >
                        @unless ($readOnlyDnd)
                            <x-slot:icon><x-icons.file-text /></x-slot:icon>
                        @endunless
                    </x-ui.file-dropzone>
                @unless ($readOnlyDnd)
                    </fieldset>
                    <div class="ui-confirmation-row bg-transparent border-0">
                        <input type="checkbox" id="noa_confirmed" class="rounded border-slate-400" data-dd-document-confirmation
                            aria-labelledby="noa-confirmation-text"
                            :checked="isNoticeOfAwardComplete" :disabled="sectionLocked || !isNoticeOfAwardUnlocked || !documents.notice_of_award.award_file"
                            @change="requestDocumentConfirmationChange('notice_of_award', $event)">
                        <span id="noa-confirmation-text">I confirm receipt of the signed Notice of Award for <strong x-text="dealerName.trim() || 'this dealer'">{{ $confirmationDealerName }}</strong>.</span>
                    </div>
                @endunless
            </div>
        </section>

        <section @class(['dd-part dd-part-flat', 'dd-document-entry' => ! $readOnlyDnd]) aria-labelledby="part-c-secretary-certificate">
            <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                <h3 id="part-c-secretary-certificate" class="dd-part-title">{{ $readOnlyDnd ? 'Part C. Secretary Certificate' : 'Secretary Certificate or Board Resolution' }}</h3>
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

                @php($showCertificate = 'areRemainingDocumentsUnlocked || Boolean(documents.secretary_certificate.notarized_file)')
                @unless ($readOnlyDnd)
                    @include('dnd.dealer-development.partials.locked-document-field', [
                        'visibleWhen' => "!({$showCertificate})",
                        'lockTitle' => 'Secretary Certificate or Board Resolution',
                        'label' => 'Upload Locked',
                    ])
                @endunless
                <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked || !areRemainingDocumentsUnlocked'"
                    replaceable :document-style="! $readOnlyDnd"
                    class="dd-dealer-document-upload" :view-action="! $readOnlyDnd" download-icon-only :download-when-locked="! $readOnlyDnd"
                    id="sc_notarized_file_input"
                    x-show="{{ $readOnlyDnd ? 'true' : $showCertificate }}" x-cloak
                    :file-error="$readOnlyDnd ? null : 'documentFileErrors.sc_notarized_file_input'"
                    title="{{ $readOnlyDnd ? 'Secretary Certificate' : 'Upload Secretary Certificate or Board Resolution' }}"
                    model="documents.secretary_certificate.notarized_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG up to 10 MB"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('secretary_certificate', 'notarized_file', $event)"
                    on-remove="clearDocumentFile('secretary_certificate', 'notarized_file', 'sc_notarized_file_input')"
                >
                    @unless ($readOnlyDnd)
                        <x-slot:icon><x-icons.file-text /></x-slot:icon>
                    @endunless
                </x-ui.file-dropzone>
            </div>
        </section>

        @if ($readOnlyDnd)
            @include('dnd.dealer-development.partials.supporting-company-files')
        @else
            @include('dnd.dealer-development.partials.company-documents')
            @include('dnd.dealer-development.partials.additional-documents')

            <section class="dd-part dd-part-flat dd-section-anchor" aria-labelledby="corporate-dispatch-question"
                id="part-e-dispatch" tabindex="-1">
                <fieldset :disabled="!areRemainingDocumentsUnlocked">
                    @include('dnd.dealer-development.partials.corporate-dispatch')
                </fieldset>
            </section>
        @endif

        <section @class(['dd-part dd-part-flat', 'dd-document-entry' => ! $readOnlyDnd]) aria-labelledby="part-e-dealer-agreement">
            <div class="dd-part-head {{ $readOnlyDnd ? '' : 'sr-only' }}">
                <h3 id="part-e-dealer-agreement" class="dd-part-title">{{ $readOnlyDnd ? 'Part E. Dealer Agreement' : 'Dealer Agreement' }}</h3>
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

                @php($showAgreement = 'isDealerAgreementUnlocked || Boolean(documents.dealer_agreement.executed_file)')
                @unless ($readOnlyDnd)
                    @include('dnd.dealer-development.partials.locked-document-field', [
                        'visibleWhen' => '!isDealerAgreementUnlocked',
                        'lockTitle' => 'Dealer Agreement',
                        'label' => 'Upload Locked',
                        'lockDescription' => 'Complete the documents above and confirm submission to the distributor.',
                    ])
                @endunless
                <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked || !isDealerAgreementUnlocked'"
                    replaceable :document-style="! $readOnlyDnd"
                    class="dd-dealer-document-upload" :view-action="! $readOnlyDnd" download-icon-only :download-when-locked="! $readOnlyDnd"
                    id="da_executed_file_input"
                    x-show="{{ $readOnlyDnd ? 'true' : $showAgreement }}" x-cloak
                    :file-error="$readOnlyDnd ? null : 'documentFileErrors.da_executed_file_input'"
                    title="{{ $readOnlyDnd ? 'Executed Dealer Agreement' : 'Upload Dealer Agreement' }}"
                    model="documents.dealer_agreement.executed_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="{{ $readOnlyDnd ? 'PDF, PNG or JPEG' : 'PDF, PNG or JPEG up to 10 MB' }}"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('dealer_agreement', 'executed_file', $event)"
                    on-remove="clearDocumentFile('dealer_agreement', 'executed_file', 'da_executed_file_input')"
                >
                    @unless ($readOnlyDnd)
                        <x-slot:icon><x-icons.file-text /></x-slot:icon>
                    @endunless
                </x-ui.file-dropzone>
            </div>
        </section>
    </div>

    @unless ($readOnlyDnd)
        @unless ($dealerClosed)
            @include('dnd.dealer-development.partials.section-actions', ['section' => 'documents'])
        @endunless
    @endunless
</x-ui.panel>
