{{-- PL-P05 — Generic Focused Reusable Requirement Edit Form Modal --}}
<x-ui.dialog
    id="plRequirementDialog"
    eyebrow="REQUIREMENT RECORD"
    title="Update Compliance Requirement"
    size="lg"
>
    <x-slot:icon><x-icons.pencil width="20" height="20" /></x-slot:icon>

    <form @submit.prevent="saveRequirement('complete')" class="grid gap-4">
        {{-- 1. Read-only Dealer & Requirement Context --}}
        <div class="grid gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs sm:grid-cols-2">
            <div>
                <span class="font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Dealership</span>
                <p class="mt-0.5 font-bold text-[var(--ui-ink-strong)]" x-text="dealer.dealer_name"></p>
            </div>
            <div>
                <span class="font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Requirement</span>
                <p class="mt-0.5 font-bold text-[var(--ui-ink-strong)]" x-text="`${formMeta.code || ''} · ${formMeta.label || ''}`"></p>
            </div>
        </div>

        <p class="m-0 text-xs text-[var(--ui-ink-muted)]" x-text="formMeta.validity_rule"></p>

        {{-- General / Validation / Simulation Error Alert --}}
        <template x-if="reqForm.generalError">
            <div class="ui-alert ui-alert-error" role="alert">
                <div class="ui-alert-content">
                    <strong class="ui-alert-title">Review Required</strong>
                    <p class="m-0" x-text="reqForm.generalError"></p>
                </div>
            </div>
        </template>

        {{-- 2. Conditional Applicability Controls (for conditional permits like Sanitary, Building Inspection, DTI, Bond) --}}
        <div class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3" x-show="formMeta.conditional" x-cloak>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="ui-field">
                    <label for="pl-req-app" class="ui-field-label">Applicability Decision</label>
                    <x-ui.select id="pl-req-app" x-model="reqForm.applicability">
                        <option value="applicable">Required / Applicable</option>
                        <option value="not_applicable">Not Applicable (Requires Reason)</option>
                        <option value="undetermined">Needs Verification</option>
                    </x-ui.select>
                    <p class="ui-field-error" role="alert" x-show="reqForm.errors.applicability" x-text="reqForm.errors.applicability" x-cloak></p>
                </div>

                <div class="ui-field">
                    <label for="pl-req-app-reason" class="ui-field-label">
                        <span>Applicability Basis / Reason</span>
                        <span class="ui-field-required" x-show="reqForm.applicability === 'not_applicable'" aria-hidden="true">*</span>
                    </label>
                    <x-ui.input
                        id="pl-req-app-reason"
                        type="text"
                        x-model="reqForm.applicabilityReason"
                        placeholder="e.g. LGU determination, workshop confirmation, or star rating"
                    />
                    <p class="ui-field-error" role="alert" x-show="reqForm.errors.applicabilityReason" x-text="reqForm.errors.applicabilityReason" x-cloak></p>
                </div>
            </div>
        </div>

        {{-- 3. Requirement-Specific Fields (shown when Applicable) --}}
        <div class="grid gap-4" x-show="reqForm.applicability === 'applicable'">
            {{-- CTC Specific Field (Secured Yes/No) --}}
            <div class="ui-field" x-show="formMeta.is_ctc" x-cloak>
                <label for="pl-req-ctc-secured" class="ui-field-label">
                    <span>Certified True Copy Secured?</span>
                    <span class="ui-field-required" aria-hidden="true">*</span>
                </label>
                <x-ui.select id="pl-req-ctc-secured" x-model="reqForm.ctcSecured">
                    <option value="no">No — Still Pending Release</option>
                    <option value="yes">Yes — Secured &amp; Ready</option>
                </x-ui.select>
                <p class="ui-field-error" role="alert" x-show="reqForm.errors.ctcSecured" x-text="reqForm.errors.ctcSecured" x-cloak></p>
            </div>

            {{-- Reference Number & Validity Date --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="ui-field">
                    <label for="pl-req-number" class="ui-field-label">
                        <span x-text="formMeta.number_label || 'Reference Number'"></span>
                        <span class="ui-field-required" x-show="!formMeta.is_ctc" aria-hidden="true">*</span>
                    </label>
                    <x-ui.input
                        id="pl-req-number"
                        type="text"
                        maxlength="120"
                        x-model="reqForm.number"
                        placeholder="Exact code/number (leading zeros preserved)"
                    />
                    <p class="ui-field-error" role="alert" x-show="reqForm.errors.number" x-text="reqForm.errors.number" x-cloak></p>
                </div>

                <div class="ui-field" x-show="formMeta.has_expiry" x-cloak>
                    <div class="dd-field-label-row">
                        <label for="pl-req-validity" class="ui-field-label">
                            <span>Validity / Expiry Date</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                        </label>
                        <button
                            type="button"
                            class="dd-inline-action-link"
                            x-show="formMeta.default_dec_31"
                            @click="applyDec31Suggestion()"
                        >
                            Set Dec 31
                        </button>
                    </div>
                    <x-ui.input id="pl-req-validity" type="date" x-model="reqForm.validityDate" />
                    <p class="ui-field-hint">Historical or already-expired dates are permitted so existing records can be encoded.</p>
                    <p class="ui-field-error" role="alert" x-show="reqForm.errors.validityDate" x-text="reqForm.errors.validityDate" x-cloak></p>
                </div>

                <div class="ui-field" x-show="!formMeta.has_expiry" x-cloak>
                    <label class="ui-field-label">Validity Rule</label>
                    <p class="ui-readonly">No expiry — excluded from expiry countdowns</p>
                </div>
            </div>

            {{-- DTI Star Rating (PL-R10) --}}
            <div class="ui-field" x-show="formMeta.has_star_rating" x-cloak>
                <label for="pl-req-star" class="ui-field-label">DTI Star Rating (Recorded from Certificate)</label>
                <x-ui.select id="pl-req-star" x-model="reqForm.starRating">
                    <option value="">Not recorded / verify rating</option>
                    <option value="1">1-Star</option>
                    <option value="2">2-Star</option>
                    <option value="3">3-Star</option>
                    <option value="4">4-Star</option>
                    <option value="5">5-Star (Triggers Performance Bond for DTI renewal)</option>
                </x-ui.select>
            </div>

            {{-- PCO Fields (PL-R16) --}}
            <div class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3" x-show="formMeta.has_pco" x-cloak>
                <div class="ui-field">
                    <label for="pl-req-pco-name" class="ui-field-label">
                        <span>Accredited Pollution Control Officer (PCO) Full Name</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                    </label>
                    <x-ui.input id="pl-req-pco-name" type="text" x-model="reqForm.pcoName" placeholder="e.g. Engr. Marisol C. Alcantara" />
                    <p class="ui-field-error" role="alert" x-show="reqForm.errors.pcoName" x-text="reqForm.errors.pcoName" x-cloak></p>
                </div>

                <label class="flex items-start gap-2 text-xs text-[var(--ui-ink)]">
                    <input type="checkbox" x-model="reqForm.pcoConfirmed" class="mt-0.5 rounded border-slate-400">
                    <span>I confirm this DENR PCO COA explicitly covers <strong x-text="dealer.dealer_name"></strong>.</span>
                </label>
                <p class="ui-field-error" role="alert" x-show="reqForm.errors.pcoConfirmed" x-text="reqForm.errors.pcoConfirmed" x-cloak></p>
            </div>

            {{-- Warning-Only Permit Address Comparison (non-blocking per S3) --}}
            <div class="grid gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3" x-show="formMeta.address_checked" x-cloak>
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span class="font-bold text-[var(--ui-ink-subtle)]">DND Lease Reference: <span class="font-normal text-[var(--ui-ink)]" x-text="dealer.site_address || 'Not recorded'"></span></span>
                    <template x-if="formAddressPreview">
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="{
                                'ui-badge-resolved': formAddressPreview.badgeVariant === 'resolved',
                                'ui-badge-in-progress': formAddressPreview.badgeVariant === 'in-progress',
                                'ui-badge-neutral': formAddressPreview.badgeVariant === 'neutral',
                            }"
                            x-text="formAddressPreview.status"
                        ></span>
                    </template>
                </div>
                <div class="ui-field">
                    <label for="pl-req-addr" class="ui-field-label">Address Printed on Permit <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional comparison — warning only, never blocks save)</span></label>
                    <x-ui.textarea id="pl-req-addr" rows="2" x-model="reqForm.recordedAddress" />
                </div>
                <p class="m-0 text-xs text-[var(--ui-status-current)] font-semibold" x-show="formAddressPreview?.status === 'Mismatch'" x-text="formAddressPreview?.note" x-cloak></p>
            </div>

            {{-- 4. Evidence Attachment Dropzone --}}
            <div class="ui-field" x-show="reqForm.reqKey !== 'bir_tin'">
                <div class="dd-field-label-row">
                    <label for="pl-req-file-input" class="ui-field-label">
                        <span>Document Evidence</span>
                        <span class="ui-field-required" x-show="formMeta.upload_required" aria-hidden="true">*</span>
                        <span class="font-normal text-[var(--ui-ink-subtle)]" x-show="!formMeta.upload_required">(Recommended, optional per workbook)</span>
                    </label>
                    <button type="button" class="dd-inline-action-link" @click="attachSampleReqMockFile()">
                        <x-icons.paperclip width="12" height="12" />
                        <span>Attach Sample Mock PDF</span>
                    </button>
                </div>

                <x-ui.file-dropzone
                    id="pl-req-file-input"
                    title="Document scan"
                    model="reqForm.fileName"
                    accept=".pdf,.jpg,.jpeg,.png"
                    formats="PDF, JPG, PNG up to 10 MB"
                    :full="false"
                    :preview="false"
                    file-error="reqForm.errors.file"
                    on-change="handleReqFile($event)"
                    on-remove="clearReqFile()"
                >
                    <x-slot:icon>
                        @php
                            $documentIcons = [
                                'scroll-text' => ['business_permit'],
                                'banknote' => ['business_permit_receipt'],
                                'copy' => ['business_permit_ctc'],
                                'shield' => ['bfp_fsic', 'cgli', 'performance_bond'],
                                'droplets' => ['sanitary_permit'],
                                'building-2' => ['building_inspection'],
                                'clipboard-check' => ['dti_permit'],
                                'landmark' => ['bir_ocn'],
                                'award' => ['dealer_denr', 'pco_denr_coa'],
                                'compass' => ['dealer_denr_hwgr'],
                            ];
                        @endphp

                        @foreach ($documentIcons as $iconName => $requirementKeys)
                            <span x-show="@js($requirementKeys).includes(reqForm.reqKey)" x-cloak>
                                <x-dynamic-component :component="'icons.'.$iconName" width="20" height="20" />
                            </span>
                        @endforeach
                        <span x-show="!@js(array_merge(...array_values($documentIcons))).includes(reqForm.reqKey)" x-cloak>
                            <x-icons.file-text width="20" height="20" />
                        </span>
                    </x-slot:icon>
                </x-ui.file-dropzone>
            </div>
        </div>

        {{-- 5. Remarks --}}
        <div class="ui-field">
            <label for="pl-req-remarks" class="ui-field-label">Remarks <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional)</span></label>
            <x-ui.textarea id="pl-req-remarks" rows="2" x-model="reqForm.remarks" placeholder="Optional follow-up notes, LGU details, or exception context" />
        </div>

        {{-- Reviewer Edge-Case Simulator --}}
        <details class="pl-proto-sim-details">
            <summary>Prototype Edge-Case Simulator</summary>
            <div class="mt-2 flex flex-wrap gap-4">
                <label class="inline-flex items-center gap-1.5">
                    <input type="checkbox" x-model="reqForm.simulateFailure" class="rounded border-slate-400">
                    <span>Simulate upload/save failure</span>
                </label>
                <label class="inline-flex items-center gap-1.5">
                    <input type="checkbox" x-model="reqForm.simulateStale" class="rounded border-slate-400">
                    <span>Simulate concurrent stale edit</span>
                </label>
            </div>
        </details>

        {{-- 6. Actions: Cancel, Save Draft (Pending), Mark Completed --}}
        <div class="ui-dialog-footer -mx-[22px] -mb-[18px] mt-2">
            <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
            <x-ui.button type="button" variant="secondary" @click="saveRequirement('draft')">
                <x-slot:icon><x-icons.save width="14" height="14" /></x-slot:icon>
                <span>Save Draft (Incomplete)</span>
            </x-ui.button>
            <x-ui.button type="submit" variant="primary">
                <x-slot:icon><x-icons.check width="14" height="14" /></x-slot:icon>
                <span>Mark Completed</span>
            </x-ui.button>
        </div>
    </form>
</x-ui.dialog>

{{-- PL-P08 — Permit History Read-Only Dialog --}}
<x-ui.dialog
    id="plPermitHistoryDialog"
    eyebrow="PERMIT HISTORY"
    title="Recorded Issuance History"
    description="Historical permits and superseded records are preserved read-only for auditability."
    size="md"
>
    <x-slot:icon><x-icons.clock width="20" height="20" /></x-slot:icon>

    <div class="grid gap-3">
        <template x-if="filteredHistory.length === 0">
            <p class="m-0 text-xs text-[var(--ui-ink-muted)]">No prior superseded permit records recorded yet for this dealership.</p>
        </template>

        <template x-for="(item, idx) in filteredHistory" :key="idx">
            <div class="pl-proto-history-item">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="ui-badge ui-badge-neutral ui-badge-sm" x-text="item.version"></span>
                        <span class="text-xs font-bold text-[var(--ui-ink-strong)]" x-text="catalog[item.requirement_key]?.label || item.requirement_key"></span>
                    </div>
                    <p class="mt-1 font-mono text-xs font-semibold text-[var(--ui-ink)]" x-text="item.number"></p>
                    <p class="mt-0.5 text-xs text-[var(--ui-ink-muted)]" x-text="item.validity_range"></p>
                    <p class="mt-0.5 text-[11px] text-[var(--ui-ink-subtle)]" x-text="`Recorded ${item.recorded_at} · ${item.recorded_by}`"></p>
                </div>

                <x-ui.button type="button" variant="secondary" size="sm" @click="previewEvidence(item.version, item.file_name, item.recorded_by)">
                    View
                </x-ui.button>
            </div>
        </template>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
