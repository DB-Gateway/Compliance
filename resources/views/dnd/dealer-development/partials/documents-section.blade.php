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
            @include('dnd.dealer-development.partials.section-status', ['complete' => $readOnlyDnd ? 'isDocumentsComplete' : 'isApplicationDocumentsComplete', 'started' => 'hasDocumentsActivity'])
        </div>
    </x-slot:actions>

    <div class="dd-parts-stack">
        <section class="dd-part dd-part-flat" aria-labelledby="part-a-business-plan">
            <div class="dd-part-head">
                <h3 id="part-a-business-plan" class="dd-part-title">Part A. Business Plan</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="bp_status" class="ui-field-label">
                            <span>Business Plan status</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                        </label>
                        <x-ui.select
                            id="bp_status"
                            required
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            aria-describedby="bp-status-help"
                            x-bind:aria-invalid="businessPlanStatusError ? 'true' : null"
                            x-model="documents.business_plan.status"
                            x-on:change="businessPlanStatusError = ''; updateStatusDate('business_plan', $event.target.value)"
                        >
                            <option value="">Select status</option>
                            <option value="submitted">Submitted</option>
                            <option value="revise">Revise</option>
                            <option value="approved">Approved</option>
                        </x-ui.select>
                        @unless ($readOnlyDnd)
                            <p id="bp-status-help" class="ui-field-hint" :class="{ 'ui-field-error': businessPlanStatusError }" aria-live="polite"
                               x-text="businessPlanStatusError || 'Uploading the final Business Plan sets the status to Approved.'"></p>
                        @endunless
                    </div>

                    <div class="ui-field">
                        <label for="bp_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="bp_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('business_plan')" x-text="statusDateDisplay('business_plan')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('business_plan')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
                        </p>
                    </div>
                </div>

                <div>
                    <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable
                        id="bp_final_file_input"
                        title="Final Business Plan"
                        model="documents.business_plan.final_plan_file"
                        accept=".pdf,.ppt,.pptx,.xlsx,.doc,.docx"
                        formats="PDF, PowerPoint, Excel or Word"
                        :readonly="$readOnlyDnd"
                        on-change="onDocumentFileSelected('business_plan', 'final_plan_file', $event)"
                        on-remove="clearDocumentFile('business_plan', 'final_plan_file', 'bp_final_file_input')"
                    />
                </div>
            </div>
        </section>

        <section class="dd-part dd-part-flat" aria-labelledby="part-b-notice-of-award">
            <div class="dd-part-head">
                <h3 id="part-b-notice-of-award" class="dd-part-title">Part B. Notice of Award</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="noa_status" class="ui-field-label">Notice of Award status</label>
                        <x-ui.select
                            id="noa_status"
                            disabled
                            x-model="documents.notice_of_award.status"
                        >
                            <option value="pending">Pending</option>
                            <option value="signed_and_notarized" @selected(filled($formState['documents']['notice_of_award']['award_file'] ?? null))>Signed and Notarized</option>
                        </x-ui.select>
                    </div>

                    <div class="ui-field">
                        <label for="noa_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="noa_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('notice_of_award')" x-text="statusDateDisplay('notice_of_award')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('notice_of_award')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
                        </p>
                    </div>
                </div>

                @unless ($readOnlyDnd)
                    <div class="dd-dropzone dd-dropzone-locked w-full" x-show="!isNoticeOfAwardUnlocked" x-cloak aria-disabled="true">
                        <span class="dd-dropzone-icon" aria-hidden="true"><x-icons.lock-keyhole width="20" height="20" /></span>
                        <span class="dd-dropzone-title">Upload locked</span>
                        <span class="dd-dropzone-sub">Upload the final Business Plan to unlock the Notice of Award upload.</span>
                    </div>
                    <fieldset class="min-w-0 w-full" x-show="isNoticeOfAwardUnlocked" x-bind:disabled="!isNoticeOfAwardUnlocked" x-cloak
                        aria-label="Notice of Award upload" @disabled(blank($formState['documents']['business_plan']['final_plan_file'] ?? null))>
                @endunless
                    <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable
                        id="noa_award_file_input"
                        title="{{ $readOnlyDnd ? 'Notice of Award' : 'Upload Notice of Award' }}"
                        model="documents.notice_of_award.award_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        on-change="onDocumentFileSelected('notice_of_award', 'award_file', $event)"
                        on-remove="clearDocumentFile('notice_of_award', 'award_file', 'noa_award_file_input')"
                    />
                @unless ($readOnlyDnd)
                    </fieldset>
                @endunless
            </div>
        </section>

        <section class="dd-part dd-part-flat" aria-labelledby="part-c-secretary-certificate">
            <div class="dd-part-head">
                <h3 id="part-c-secretary-certificate" class="dd-part-title">Part C. Secretary Certificate</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="sc_status" class="ui-field-label">Status</label>
                        <x-ui.select
                            id="sc_status"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="documents.secretary_certificate.notarization_status"
                            x-bind:aria-invalid="secretaryCertificateError ? 'true' : null"
                            x-bind:aria-describedby="{{ $readOnlyDnd ? 'null' : 'secretaryCertificateError ? \'sc-status-error\' : (!hasSecretaryCertFile ? \'sc-status-help\' : null)' }}"
                            x-on:change="secretaryCertificateError = ''; updateStatusDate('secretary_certificate', $event.target.value)"
                        >
                            <option value="pending_notarization" selected>Pending</option>
                            <option value="notarized">Signed and Notarized</option>
                        </x-ui.select>
                        @unless ($readOnlyDnd)
                            <p id="sc-status-help" class="ui-field-hint" x-show="!hasSecretaryCertFile && !secretaryCertificateError" x-cloak>
                                Signed and Notarized requires a certificate before saving.
                            </p>
                            <p id="sc-status-error" class="ui-field-error" role="alert" x-show="secretaryCertificateError" x-text="secretaryCertificateError" x-cloak></p>
                        @endunless
                    </div>

                    <div class="ui-field">
                        <label for="sc_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="sc_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('secretary_certificate')" x-text="statusDateDisplay('secretary_certificate')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('secretary_certificate')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
                        </p>
                    </div>

                    <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable
                        id="sc_notarized_file_input"
                        title="{{ $readOnlyDnd ? 'Secretary Certificate' : 'Upload Secretary Certificate' }}"
                        model="documents.secretary_certificate.notarized_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG up to 10 MB"
                        :readonly="$readOnlyDnd"
                        on-change="onDocumentFileSelected('secretary_certificate', 'notarized_file', $event)"
                        on-remove="clearDocumentFile('secretary_certificate', 'notarized_file', 'sc_notarized_file_input')"
                    />
                </div>
            </div>
        </section>

        @if ($readOnlyDnd)
            @include('dnd.dealer-development.partials.supporting-company-files')
        @endif

        <section class="dd-part dd-part-flat" aria-labelledby="part-e-dealer-agreement">
            <div class="dd-part-head">
                <h3 id="part-e-dealer-agreement" class="dd-part-title">Part {{ $readOnlyDnd ? 'E' : 'D' }}. Dealer Agreement</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="da_status" class="ui-field-label">Agreement Status</label>
                        <x-ui.select
                            id="da_status"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="documents.dealer_agreement.status"
                            x-on:change="updateStatusDate('dealer_agreement', $event.target.value)"
                        >
                            <option value="pending">Pending</option>
                            <option value="executed">Signed &amp; notarized</option>
                        </x-ui.select>
                    </div>

                    <div class="ui-field">
                        <label for="da_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="da_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('dealer_agreement')" x-text="statusDateDisplay('dealer_agreement')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('dealer_agreement')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
                        </p>
                    </div>
                </div>

                <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                    replaceable
                    id="da_executed_file_input"
                    title="{{ $readOnlyDnd ? 'Executed Dealer Agreement' : 'Upload Executed Dealer Agreement' }}"
                    model="documents.dealer_agreement.executed_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG"
                    :readonly="$readOnlyDnd"
                    on-change="onDocumentFileSelected('dealer_agreement', 'executed_file', $event)"
                    on-remove="clearDocumentFile('dealer_agreement', 'executed_file', 'da_executed_file_input')"
                />
            </div>
        </section>

        @unless ($readOnlyDnd)
            <section class="dd-part dd-part-flat dd-section-anchor" aria-labelledby="part-e-dispatch-heading"
                id="part-e-dispatch" tabindex="-1">
                <div class="dd-part-head">
                    <h3 id="part-e-dispatch-heading" class="dd-part-title">Part E. Dispatch to Distributor</h3>
                </div>

                @include('dnd.dealer-development.partials.corporate-dispatch')
            </section>
        @endunless
    </div>

    @unless ($readOnlyDnd)
        @include('dnd.dealer-development.partials.section-actions', ['section' => 'documents'])
    @endunless
</x-ui.panel>
