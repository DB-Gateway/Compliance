<x-ui.panel
    id="section-documents"
    data-dd-section="documents"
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
                        <label for="bp_date" class="ui-field-label">Date Updated</label>
                        <x-ui.input
                            id="bp_date"
                            type="date"
                            x-bind:value="documents.business_plan.date" readonly
                        />
                    </div>
                </div>

                <x-ui.file-dropzone
                    id="bp_final_file_input"
                    title="Upload Final Business Plan"
                    model="documents.business_plan.final_plan_file"
                    accept=".pdf,.ppt,.pptx,.xlsx,.doc,.docx"
                    formats="PDF, PowerPoint, Excel or Word"
                    x-show="isBusinessPlanApproved || documents.business_plan.final_plan_file"
                    x-cloak
                />
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-b-secretary-certificate">
            <div class="dd-part-head">
                <h3 id="part-b-secretary-certificate" class="dd-part-title">Part B. Secretary Certificate</h3>
                <button
                    type="button"
                    class="dd-template-btn"
                    @click="openSecretaryCertTemplateModal()"
                >
                    <x-icons.download width="14" height="14" />
                    <span>Download Word Template</span>
                </button>
            </div>

            <div class="dd-part-box">
                <div class="dd-part-grid-2">
                    <div class="ui-field">
                        <label for="sc_signatory_name" class="ui-field-label">Authorized Signatory Name</label>
                        <x-ui.input
                            id="sc_signatory_name"
                            type="text"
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
                        <label for="sc_notarization_status" class="ui-field-label">Notarization Status</label>
                        <x-ui.select
                            id="sc_notarization_status"
                            x-model="documents.secretary_certificate.notarization_status"
                            x-on:change="isDirty = true"
                        >
                            <option value="pending_notarization">Pending Notarization (In Legal)</option>
                            <option value="draft_generated">Draft Generated</option>
                            <option value="notarized">Notarized &amp; Executed</option>
                            <option value="reused">Reused Same-Company File</option>
                        </x-ui.select>
                    </div>

                    <x-ui.file-dropzone
                        id="sc_notarized_file_input"
                        title="Upload Notarized Document"
                        model="documents.secretary_certificate.notarized_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                    />
                </div>
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-c-other-documents">
            <div class="dd-part-head">
                <h3 id="part-c-other-documents" class="dd-part-title">Part C. Other Documents</h3>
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

            <div class="dd-dispatch-bar">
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

                    <x-ui.input
                        id="other_docs_dispatched_date"
                        type="date"
                        class="dd-dispatch-date"
                        aria-label="Date dispatched to distributor"
                        x-bind:value="documents.other_documents.dispatched_date"
                        x-bind:disabled="documents.other_documents.dispatched !== 'yes'" readonly
                    />
                </div>
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-d-dealer-agreement">
            <div class="dd-part-head">
                <h3 id="part-d-dealer-agreement" class="dd-part-title">Part D. Dealer Agreement</h3>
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
                        <label for="da_date" class="ui-field-label">Date Received / Executed</label>
                        <x-ui.input
                            id="da_date"
                            type="date"
                            x-bind:value="documents.dealer_agreement.date" readonly
                        />
                    </div>
                </div>

                <x-ui.file-dropzone
                    id="da_executed_file_input"
                    title="Upload Executed Dealer Agreement"
                    model="documents.dealer_agreement.executed_file"
                    accept=".pdf,.png,.jpg,.jpeg"
                    formats="PDF, PNG or JPEG"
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
