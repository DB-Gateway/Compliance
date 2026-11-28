<x-ui.panel
    id="section-documents"
    data-dd-section="documents"
    disclosure="documents"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('documents')"
    title="Documents"
    title-id="documents-heading"
>
    <x-slot:icon>
        <x-icons.file-text width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span x-show="getStepStatus('documents') === 'completed'" x-cloak>
            <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
        </span>
        <span x-show="getStepStatus('documents') === 'incomplete'" x-cloak>
            <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
        </span>
        <span x-show="getStepStatus('documents') === 'active' || getStepStatus('documents') === 'pending'">
            <x-ui.badge variant="info" size="sm" :dot="true">Step 2 of {{ count($steps) }}</x-ui.badge>
        </span>
    </x-slot:actions>

    <div class="dd-parts-stack">
        <details class="text-sm" x-show="remainingDocumentMilestones.length" x-cloak>
            <summary class="cursor-pointer font-semibold">Remaining document requirements</summary>
            <ul class="mt-1 list-disc space-y-1 pl-5">
                <template x-for="milestone in remainingDocumentMilestones" :key="milestone">
                    <li x-text="milestone"></li>
                </template>
            </ul>
        </details>
        <section class="dd-part" aria-labelledby="part-a-business-plan">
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
                        <p id="bp-status-help" class="text-sm" aria-live="polite"
                           x-text="businessPlanStatusError || businessPlanGuidance"></p>
                    </div>

                    <div class="ui-field">
                        <label for="bp_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="bp_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('business_plan')" x-text="statusDateDisplay('business_plan')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('business_plan')">Auto-Updated</em>
                        </p>
                    </div>
                </div>

                <x-ui.file-dropzone
                    id="bp_final_file_input"
                    title="Upload Final Business Plan"
                    model="documents.business_plan.final_plan_file"
                    accept=".pdf,.ppt,.pptx,.xlsx,.doc,.docx"
                    formats="PDF, PowerPoint, Excel or Word"
                    on-change="onDocumentFileSelected('business_plan', 'final_plan_file', $event)"
                    on-remove="clearDocumentFile('business_plan', 'final_plan_file', 'bp_final_file_input')"
                    x-show="isBusinessPlanApproved || documents.business_plan.final_plan_file"
                    x-cloak
                />
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-b-notice-of-award">
            <div class="dd-part-head">
                <h3 id="part-b-notice-of-award" class="dd-part-title">Part B. Notice of Award</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="noa_status" class="ui-field-label">Notice of Award status</label>
                        <x-ui.select
                            id="noa_status"
                            x-model="documents.notice_of_award.status"
                            x-bind:disabled="!isNoticeOfAwardUnlocked && documents.notice_of_award.status !== 'received'"
                            x-bind:aria-describedby="!isNoticeOfAwardUnlocked ? 'noa-status-help' : null"
                            x-on:change="businessPlanStatusError = ''; updateStatusDate('notice_of_award', $event.target.value)"
                        >
                            <option value="pending">Pending Receipt</option>
                            <option value="received">Received</option>
                        </x-ui.select>
                        <p id="noa-status-help" class="text-sm" x-show="!isNoticeOfAwardUnlocked" x-cloak>
                            Record Business Plan approval and upload the final Business Plan to confirm receipt and attach the notice.
                        </p>
                    </div>

                    <div class="ui-field">
                        <label for="noa_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="noa_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('notice_of_award')" x-text="statusDateDisplay('notice_of_award')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('notice_of_award')">Auto-Updated</em>
                        </p>
                    </div>
                </div>

                <x-ui.file-dropzone
                    id="noa_award_file_input"
                    title="Upload Notice of Award"
                    model="documents.notice_of_award.award_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG"
                    on-change="onDocumentFileSelected('notice_of_award', 'award_file', $event)"
                    on-remove="clearDocumentFile('notice_of_award', 'award_file', 'noa_award_file_input')"
                    x-show="isNoticeOfAwardUnlocked || documents.notice_of_award.award_file"
                    x-cloak
                />
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-c-secretary-certificate">
            <div class="dd-part-head">
                <h3 id="part-c-secretary-certificate" class="dd-part-title">Part C. Secretary Certificate</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="sc_signatory_name" class="ui-field-label">Authorized Signatory Name</label>
                        <x-ui.input
                            id="sc_signatory_name"
                            type="text"
                            maxlength="200"
                            x-model="documents.secretary_certificate.signatory_name"
                            x-on:input="isDirty = true"
                        />
                    </div>

                    <div class="ui-field">
                        <label for="sc_applying_company" class="ui-field-label">Applying Company</label>
                        <x-ui.input
                            id="sc_applying_company"
                            type="text"
                            x-bind:value="companyName || 'Select company in Dealer Information'"
                            readonly
                        />
                    </div>

                    <div class="ui-field">
                        <label for="sc_status" class="ui-field-label">Status</label>
                        <x-ui.select
                            id="sc_status"
                            x-model="documents.secretary_certificate.notarization_status"
                            x-bind:aria-describedby="!hasSecretaryCertFile && !isSecretaryCertificateCreating ? 'sc-status-help' : null"
                            x-on:change="updateStatusDate('secretary_certificate', $event.target.value)"
                        >
                            <option value="draft_generated">Create</option>
                            <option value="pending_notarization" selected>Pending</option>
                            <option value="notarized" x-bind:disabled="!hasSecretaryCertFile && documents.secretary_certificate.notarization_status !== 'notarized'">Signed &amp; notarized</option>
                        </x-ui.select>
                        <p id="sc-status-help" class="text-sm" x-show="!hasSecretaryCertFile && !isSecretaryCertificateCreating" x-cloak>
                            Upload the notarized document before marking it Signed &amp; notarized.
                        </p>
                    </div>

                    <div class="ui-field">
                        <label for="sc_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="sc_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('secretary_certificate')" x-text="statusDateDisplay('secretary_certificate')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('secretary_certificate')">Auto-Updated</em>
                        </p>
                    </div>

                    <div class="ui-field-full dd-repo-list" x-show="isSecretaryCertificateCreating" x-cloak>
                        <div class="dd-repo-row">
                            <div class="dd-repo-row-main">
                                <x-icons.file-text width="18" height="18" class="shrink-0" />
                                <span class="dd-repo-title min-w-0 break-words">{{ $secretaryCertificateFilename }}</span>
                            </div>

                            <div class="dd-repo-row-actions flex-wrap">
                                <x-ui.button type="button" variant="secondary" size="sm" data-dialog-open="secCertDraftDialog" aria-haspopup="dialog">
                                    <x-slot:icon><x-icons.eye width="15" height="15" /></x-slot:icon>
                                    Preview
                                </x-ui.button>
                                <x-ui.button type="button" variant="secondary" size="sm" data-filename="{{ $secretaryCertificateFilename }}" x-on:click="downloadSecretaryCertificate($el.dataset.filename)" x-bind:disabled="isDownloadingSecretaryCertificate">
                                    <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                                    Download
                                </x-ui.button>
                            </div>
                        </div>
                    </div>

                    <x-ui.file-dropzone
                        id="sc_notarized_file_input"
                        title="Upload Notarized Document"
                        model="documents.secretary_certificate.notarized_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        on-change="onDocumentFileSelected('secretary_certificate', 'notarized_file', $event)"
                        on-remove="clearDocumentFile('secretary_certificate', 'notarized_file', 'sc_notarized_file_input')"
                        x-show="!isSecretaryCertificateCreating"
                        x-cloak
                    />
                </div>
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-d-other-documents">
            <div class="dd-part-head">
                <h3 id="part-d-other-documents" class="dd-part-title">Part D. Other Documents</h3>
            </div>

            <div class="dd-repo-list" role="list" aria-label="Verified corporate documents">
                <template x-for="doc in corporateDocumentsList" :key="doc.id">
                    <div class="dd-repo-row" role="listitem">
                        <div class="dd-repo-row-main">
                            <span class="dd-repo-check" aria-hidden="true">
                                <x-icons.circle-check width="15" height="15" />
                            </span>
                            <div style="min-width: 0;">
                                <span class="dd-repo-title" x-text="doc.title"></span>
                                <span class="dd-repo-sub" x-text="doc.subtitle"></span>
                            </div>
                        </div>

                        <div class="dd-repo-row-actions">
                            <x-ui.badge variant="resolved" size="sm">On File</x-ui.badge>
                            <button
                                type="button"
                                class="dd-view-pdf-btn"
                                @click="openCorporateDocPreview(doc)"
                            >
                                <x-icons.download width="13" height="13" />
                                <span>View PDF</span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="dd-part-box dd-dispatch-bar">
                <div class="dd-dispatch-label">
                    <strong>Have all corporate documents been dispatched to the Distributor?</strong>
                </div>

                <div class="dd-dispatch-controls">
                    <label class="dd-radio-label">
                        <input
                            type="radio"
                            name="other_docs_dispatched"
                            value="yes"
                            x-model="documents.other_documents.dispatched"
                            @change="updateStatusDate('other_documents', $event.target.value)"
                        >
                        <span>Yes, Transmitted</span>
                    </label>

                    <label class="dd-radio-label">
                        <input
                            type="radio"
                            name="other_docs_dispatched"
                            value="not_yet"
                            x-model="documents.other_documents.dispatched"
                            @change="updateStatusDate('other_documents', $event.target.value)"
                        >
                        <span>Not Yet</span>
                    </label>

                    <p
                        id="other_docs_dispatched_date"
                        class="dd-auto-date dd-dispatch-auto-date"
                        aria-label="Date dispatched to distributor"
                        aria-live="polite"
                    >
                        <span x-show="statusDateDisplay('other_documents')" x-text="statusDateDisplay('other_documents')" x-cloak></span>
                        <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('other_documents')">Auto-Updated</em>
                    </p>
                </div>
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-e-dealer-agreement">
            <div class="dd-part-head">
                <h3 id="part-e-dealer-agreement" class="dd-part-title">Part E. Dealer Agreement</h3>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="da_status" class="ui-field-label">Agreement Status</label>
                        <x-ui.select
                            id="da_status"
                            x-model="documents.dealer_agreement.status"
                            x-on:change="updateStatusDate('dealer_agreement', $event.target.value)"
                        >
                            <option value="pending">Pending Final Draft</option>
                            <option value="final_draft_received">Final Draft Received</option>
                            <option value="executed">Signed &amp; Notarized (Executed)</option>
                        </x-ui.select>
                    </div>

                    <div class="ui-field">
                        <label for="da_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="da_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('dealer_agreement')" x-text="statusDateDisplay('dealer_agreement')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('dealer_agreement')">Auto-Updated</em>
                        </p>
                    </div>
                </div>

                <x-ui.file-dropzone
                    id="da_executed_file_input"
                    title="Upload Executed Dealer Agreement"
                    model="documents.dealer_agreement.executed_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG"
                    on-change="onDocumentFileSelected('dealer_agreement', 'executed_file', $event)"
                    on-remove="clearDocumentFile('dealer_agreement', 'executed_file', 'da_executed_file_input')"
                />
            </div>
        </section>
    </div>

    <x-slot:footer>
        <div class="dd-section-footer">
            <x-ui.button
                type="button"
                variant="secondary"
                x-on:click="navigateToStep('dealer-information')"
            >
                Back to Dealer Info
            </x-ui.button>

            <div class="dd-section-footer-right">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    x-on:click="submitSection('draft', 'documents')"
                    x-bind:disabled="isSubmitting"
                >
                    <x-slot:icon><x-icons.save width="15" height="15" /></x-slot:icon>
                    <span>Save as Draft</span>
                </x-ui.button>

                <x-ui.button
                    type="button"
                    variant="primary"
                    x-on:click="submitSection('continue', 'documents')"
                    x-bind:disabled="isSubmitting"
                >
                    <span>Save &amp; Continue</span>
                    <x-slot:trailing><x-icons.arrow-right width="15" height="15" /></x-slot:trailing>
                </x-ui.button>
            </div>
        </div>
    </x-slot:footer>
</x-ui.panel>
