@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
    $supportingUploadErrors = $errors->getBag('uploadSupportingDocuments');
@endphp

<x-ui.panel
    id="section-documents"
    data-dd-section="documents"
    disclosure="documents"
    :initially-open="$readOnlyDnd"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('documents')"
    title="Documents"
    title-id="documents-heading"
>
    <x-slot:icon>
        <x-icons.file-text width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        @include('dnd.dealer-development.partials.section-status', ['complete' => 'isDocumentsComplete', 'started' => 'hasDocumentsActivity'])
    </x-slot:actions>

    <div class="dd-parts-stack">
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
                            :disabled="$readOnlyDnd"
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
                               x-text="businessPlanStatusError || businessPlanGuidance"></p>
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

                <div
                    @unless ($readOnlyDnd)
                        x-show="isBusinessPlanApproved || documents.business_plan.final_plan_file"
                        x-cloak
                    @endunless
                >
                    <x-ui.file-dropzone
                        id="bp_final_file_input"
                        title="{{ $readOnlyDnd ? 'Final Business Plan' : 'Upload Final Business Plan' }}"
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
                            :disabled="$readOnlyDnd"
                            x-model="documents.notice_of_award.status"
                            x-bind:disabled="{{ $readOnlyDnd ? 'true' : '!isNoticeOfAwardUnlocked && documents.notice_of_award.status !== \'received\'' }}"
                            x-bind:aria-describedby="!isNoticeOfAwardUnlocked ? 'noa-status-help' : null"
                            x-on:change="businessPlanStatusError = ''; updateStatusDate('notice_of_award', $event.target.value)"
                        >
                            <option value="pending">Pending Receipt</option>
                            <option value="received">Received</option>
                        </x-ui.select>
                        @unless ($readOnlyDnd)
                            <p id="noa-status-help" class="ui-field-hint" x-show="!isNoticeOfAwardUnlocked" x-cloak>
                                Record Business Plan approval and upload the final Business Plan to confirm receipt and attach the notice.
                            </p>
                        @endunless
                    </div>

                    <div class="ui-field">
                        <label for="noa_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="noa_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('notice_of_award')" x-text="statusDateDisplay('notice_of_award')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('notice_of_award')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
                        </p>
                    </div>
                </div>

                <div
                    @unless ($readOnlyDnd)
                        x-show="isNoticeOfAwardUnlocked || documents.notice_of_award.award_file"
                        x-cloak
                    @endunless
                >
                    <x-ui.file-dropzone
                        id="noa_award_file_input"
                        title="{{ $readOnlyDnd ? 'Notice of Award' : 'Upload Notice of Award' }}"
                        model="documents.notice_of_award.award_file"
                        accept=".pdf,.png,.jpg,.jpeg"
                        formats="PDF, PNG or JPEG"
                        :readonly="$readOnlyDnd"
                        on-change="onDocumentFileSelected('notice_of_award', 'award_file', $event)"
                        on-remove="clearDocumentFile('notice_of_award', 'award_file', 'noa_award_file_input')"
                    />
                </div>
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
                            placeholder="e.g., Maria Santos"
                            type="text"
                            maxlength="200"
                            :disabled="$readOnlyDnd"
                            x-model="documents.secretary_certificate.signatory_name"
                            x-on:input="isDirty = true"
                        />
                    </div>

                    <div class="ui-field">
                        <label for="sc_applying_company" class="ui-field-label">Applying Company</label>
                        <x-ui.input
                            id="sc_applying_company"
                            placeholder="Select a company in Dealer Information"
                            type="text"
                            x-bind:value="companyName"
                            readonly
                            :disabled="$readOnlyDnd"
                        />
                    </div>

                    <div class="ui-field">
                        <label for="sc_status" class="ui-field-label">Status</label>
                        <x-ui.select
                            id="sc_status"
                            :disabled="$readOnlyDnd"
                            x-model="documents.secretary_certificate.notarization_status"
                            x-bind:aria-describedby="!hasSecretaryCertFile && !isSecretaryCertificateCreating ? 'sc-status-help' : null"
                            x-on:change="updateStatusDate('secretary_certificate', $event.target.value)"
                        >
                            <option value="draft_generated">Create</option>
                            <option value="pending_notarization" selected>Pending</option>
                            <option value="notarized" x-bind:disabled="!hasSecretaryCertFile && documents.secretary_certificate.notarization_status !== 'notarized'">Signed &amp; notarized</option>
                        </x-ui.select>
                        @unless ($readOnlyDnd)
                            <p id="sc-status-help" class="ui-field-hint" x-show="!hasSecretaryCertFile && !isSecretaryCertificateCreating" x-cloak>
                                Upload the notarized document before marking it Signed &amp; notarized.
                            </p>
                        @endunless
                    </div>

                    <div class="ui-field">
                        <label for="sc_date" class="ui-field-label">Date &amp; Time</label>
                        <p id="sc_date" class="dd-auto-date" aria-live="polite">
                            <span x-show="statusDateDisplay('secretary_certificate')" x-text="statusDateDisplay('secretary_certificate')" x-cloak></span>
                            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('secretary_certificate')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
                        </p>
                    </div>

                    @unless ($readOnlyDnd)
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
                    @endunless

                    <div
                        class="ui-field-full"
                        @unless ($readOnlyDnd)
                            x-show="!isSecretaryCertificateCreating"
                            x-cloak
                        @endunless
                    >
                        <x-ui.file-dropzone
                            id="sc_notarized_file_input"
                            title="{{ $readOnlyDnd ? 'Notarized Secretary Certificate' : 'Upload Notarized Document' }}"
                            model="documents.secretary_certificate.notarized_file"
                            accept=".pdf,.png,.jpg,.jpeg"
                            formats="PDF, PNG or JPEG"
                            :readonly="$readOnlyDnd"
                            on-change="onDocumentFileSelected('secretary_certificate', 'notarized_file', $event)"
                            on-remove="clearDocumentFile('secretary_certificate', 'notarized_file', 'sc_notarized_file_input')"
                        />
                    </div>
                </div>
            </div>
        </section>

        <section class="dd-part" aria-labelledby="part-d-other-documents">
            <div class="dd-part-head">
                <h3 id="part-d-other-documents" class="dd-part-title">Part D. Other Documents</h3>
            </div>

            @if ($readOnlyDnd && isset($supportingCorporateDocs) && isset($site))
                @php
                    $lackingSupportingKeys = $lackingSupportingDocKeys ?? [];
                    $lackingSupportingLabels = collect($supportingCorporateDocs)
                        ->whereIn('key', $lackingSupportingKeys)
                        ->pluck('label')
                        ->values()
                        ->all();
                @endphp
                <div
                    id="supporting-other-docs-upload"
                    class="dd-part-box"
                    x-data="{
                        picked: { vat_2303: '', sec_registration: '', gis: '' },
                        lackingPulse: @js($lackingSupportingKeys),
                        lackingToastOpen: @js($lackingSupportingLabels !== []),
                        init() {
                            if (this.lackingPulse.length) {
                                this.$nextTick(() => {
                                    const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                                    this.$el.scrollIntoView({
                                        behavior: prefersReduced ? 'auto' : 'smooth',
                                        block: 'center',
                                    });
                                });
                                setTimeout(() => {
                                    this.lackingPulse = [];
                                    this.lackingToastOpen = false;
                                }, 3000);
                            }
                        },
                        get hasPicked() {
                            return Boolean(this.picked.vat_2303 || this.picked.sec_registration || this.picked.gis);
                        }
                    }"
                >
                    @if ($supportingUploadErrors->any())
                        <x-ui.alert variant="error" title="Please fix the following" :messages="$supportingUploadErrors->all()" class="mb-3" />
                    @endif

                    @if ($lackingSupportingLabels !== [])
                        <div
                            class="pl-part-toast"
                            role="status"
                            aria-live="polite"
                            x-show="lackingToastOpen && lackingPulse.length > 0"
                            x-transition.opacity.duration.200ms
                        >
                            <div class="pl-part-toast-main">
                                <span class="pl-part-toast-icon" aria-hidden="true">
                                    <x-icons.triangle-alert width="15" height="15" />
                                </span>
                                <span class="pl-part-toast-text">
                                    <strong>Lacking {{ \Illuminate\Support\Str::plural('document', count($lackingSupportingLabels)) }}:</strong>
                                    {{ implode(', ', $lackingSupportingLabels) }}. Upload the highlighted {{ \Illuminate\Support\Str::plural('field', count($lackingSupportingLabels)) }} below.
                                </span>
                            </div>
                            <button
                                type="button"
                                class="pl-part-toast-close"
                                aria-label="Dismiss lacking documents notice"
                                @click="lackingToastOpen = false"
                            >
                                <x-icons.x width="13" height="13" />
                            </button>
                        </div>
                    @endif

                    <form
                        method="POST"
                        action="{{ route('permits-licenses.sites.supporting-documents.store', $site) }}"
                        enctype="multipart/form-data"
                        class="grid gap-4"
                    >
                        @csrf
                        <div class="dd-lease-doc-grid">
                            @foreach ($supportingCorporateDocs as $corpDoc)
                                @php
                                    $inputId = 'supporting_corp_'.$corpDoc['key'];
                                    $isLackingCorp = in_array($corpDoc['key'], $lackingSupportingKeys, true);
                                @endphp
                                <div class="grid content-between gap-3 rounded-lg border border-[var(--ui-border)] bg-white p-3.5">
                                    <div class="grid gap-1.5">
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="text-sm font-bold text-[var(--ui-ink-strong)]">{{ $corpDoc['label'] }}</span>
                                            <x-ui.badge :variant="$corpDoc['available'] ? 'resolved' : 'pending'" size="sm">
                                                {{ $corpDoc['available'] ? 'On File · v'.$corpDoc['version'] : 'Pending' }}
                                            </x-ui.badge>
                                        </div>

                                        @if ($corpDoc['available'])
                                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] px-2.5 py-2 text-xs">
                                                <span class="min-w-0 truncate font-medium text-[var(--ui-ink)]" title="{{ $corpDoc['file_name'] }}">
                                                    {{ $corpDoc['file_name'] }}
                                                </span>
                                                <div class="flex shrink-0 items-center gap-2">
                                                    <button
                                                        type="button"
                                                        class="dd-inline-action-link"
                                                        @click="$dispatch('company-document-preview', @js([
                                                            'title' => $corpDoc['label'].' — '.($site->company?->legal_name ?? ''),
                                                            'file_name' => $corpDoc['file_name'],
                                                            'preview_url' => $corpDoc['preview_url'],
                                                            'download_url' => $corpDoc['download_url'],
                                                        ]))"
                                                    >
                                                        Preview
                                                    </button>
                                                    <a class="dd-inline-action-link" href="{{ $corpDoc['download_url'] }}">Download</a>
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    @if ($site->company?->is_active)
                                        <div
                                            @if ($isLackingCorp) data-lacking-upload="{{ $corpDoc['key'] }}" @endif
                                            :class="{ 'pl-lacking-upload': lackingPulse.includes('{{ $corpDoc['key'] }}') && !picked.{{ $corpDoc['key'] }} }"
                                        >
                                            <x-ui.file-dropzone
                                                :id="$inputId"
                                                :name="'files['.$corpDoc['key'].']'"
                                                :title="$corpDoc['available'] ? 'Replace '.$corpDoc['label'] : 'Upload '.$corpDoc['label']"
                                                :model="'picked.'.$corpDoc['key']"
                                                accept=".pdf,.jpg,.jpeg,.png"
                                                formats="PDF, JPG or PNG up to 10 MB"
                                                :full="false"
                                                :compact="true"
                                                :preview="false"
                                                :on-change="'if ($event.target.files.length) { picked.'.$corpDoc['key'].' = $event.target.files[0].name; }'"
                                                :on-remove="'picked.'.$corpDoc['key'].' = \'\'; const el = document.getElementById(\''.$inputId.'\'); if (el) el.value = \'\';'"
                                            >
                                                <x-slot:icon>
                                                    <x-icons.file-text width="20" height="20" />
                                                </x-slot:icon>
                                            </x-ui.file-dropzone>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        @if ($site->company?->is_active)
                            <div class="flex justify-end border-t border-[var(--ui-divider)] pt-3">
                                <x-ui.button type="submit" variant="primary" size="sm" x-bind:disabled="!hasPicked">
                                    <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                                    Upload Selected Documents
                                </x-ui.button>
                            </div>
                        @endif
                    </form>
                </div>
            @else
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
                                <span x-show="doc.available"><x-ui.badge variant="resolved" size="sm">On File</x-ui.badge></span>
                                <span x-show="!doc.available">File unavailable</span>
                                <button
                                    type="button"
                                    class="dd-view-pdf-btn"
                                    x-show="doc.available"
                                    @click="openCorporateDocPreview(doc)"
                                >
                                    <x-icons.download width="13" height="13" />
                                    <span>View file</span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
                <p class="dd-repo-sub" x-show="!corporateDocumentsList.length" x-text="companyId ? 'No shared corporate files for this company.' : 'Select a company to see its files.'"></p>
            @endif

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
                            @disabled($readOnlyDnd)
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
                            @disabled($readOnlyDnd)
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
                        <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('other_documents')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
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
                            :disabled="$readOnlyDnd"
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

                <x-ui.file-dropzone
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
    </div>

</x-ui.panel>
