@php
    $protoConfig = [
        'dataset' => $prototypeData,
        'companyKey' => $companyKey,
        'fallbackCompany' => $company,
        'routes' => [
            'dashboard' => route('permits-licenses.dashboard'),
            'companyIndex' => route('permits-licenses.company-documents.index'),
            'companyShowBase' => url('/permits-licenses/company-documents'),
            'dealerIndex' => route('permits-licenses.dealer-compliance.index'),
            'dealerShowBase' => url('/permits-licenses/dealer-compliance'),
            'renewalIndex' => route('permits-licenses.renewals.index'),
            'renewalShowBase' => url('/permits-licenses/renewals'),
        ],
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $company['legal_name'] }}</h1>
    </x-slot:topbar-header>

    <div
        class="pl-proto-page"
        x-data="plCompanyDocsShow(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        {{-- Back & Cross-Department Handoff Preview Row --}}
        <div class="pl-proto-nav-row">
            <x-ui.button :href="$backUrl" variant="secondary" size="sm">
                &larr; Back to Company Documents
            </x-ui.button>

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button type="button" variant="secondary" size="sm" @click="openDndPreview()">
                    <x-slot:icon><x-icons.eye width="14" height="14" /></x-slot:icon>
                    <span>Preview DND Read-Only View</span>
                </x-ui.button>
            </div>
        </div>

        {{-- Archived Read-Only Notice --}}
        <template x-if="company && !company.is_active">
            <x-ui.alert variant="warning" title="Archived Legal Company (Read-Only)">
                <span x-text="company.archived_note || 'This company is inactive in the DND registry. Existing corporate documents remain downloadable for audit history, but new uploads are disabled.'"></span>
            </x-ui.alert>
        </template>

        {{-- Read-Only Company Master Summary --}}
        <x-ui.panel
            :title="$company['legal_name']"
            :subtitle="'Read-only master record from '.$company['source_department']"
        >
            <x-slot:icon><x-icons.building-2 width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <span
                    class="ui-badge ui-badge-sm"
                    :class="company.is_active ? 'ui-badge-active' : 'ui-badge-closed'"
                    x-text="company.is_active ? 'Active Company' : 'Archived (Read-Only)'"
                ></span>
                <span
                    class="ui-badge ui-badge-sm pl-proto-num"
                    :class="completedCount === 3 ? 'ui-badge-resolved' : 'ui-badge-in-progress'"
                    x-text="`${completedCount}/3 Documents Completed`"
                ></span>
            </x-slot:actions>

            <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-[11px] font-extrabold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Company Code</dt>
                    <dd class="mt-0.5 font-bold text-[var(--ui-ink-strong)]" x-text="company.code"></dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-[11px] font-extrabold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Head Office Legal Address (DND)</dt>
                    <dd class="mt-0.5 font-medium text-[var(--ui-ink)]" x-text="company.legal_address"></dd>
                </div>
                <div>
                    <dt class="text-[11px] font-extrabold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Linked Dealerships</dt>
                    <dd class="mt-0.5 text-[var(--ui-ink)]">
                        <template x-if="(company.linked_dealer_names || []).length > 0">
                            <span x-text="company.linked_dealer_names.join(', ')"></span>
                        </template>
                        <template x-if="(company.linked_dealer_names || []).length === 0">
                            <span class="text-[var(--ui-ink-subtle)]">None active</span>
                        </template>
                    </dd>
                </div>
            </dl>
        </x-ui.panel>

        {{-- Three Corporate Document Requirement Cards (PL-R01 VAT 2303, PL-R02 SEC, PL-R03 GIS) --}}
        <section aria-label="Corporate document requirements" class="pl-proto-doc-grid">
            <template x-for="typeKey in ['vat_2303', 'sec_registration', 'gis']" :key="typeKey">
                <article
                    class="pl-proto-doc-card"
                    :class="{
                        'is-completed': company.documents[typeKey].status === 'Completed' && company.documents[typeKey].file_available !== false,
                        'is-pending': company.documents[typeKey].status !== 'Completed',
                        'is-unavailable': company.documents[typeKey].status === 'Completed' && company.documents[typeKey].file_available === false,
                    }"
                >
                    <div class="flex flex-col gap-3">
                        <div class="pl-proto-doc-head">
                            <div class="min-w-0">
                                <span class="pl-proto-doc-code" x-text="`${docTypes[typeKey].code} Ã‚Â· ${docTypes[typeKey].workbook_source}`"></span>
                                <h2 class="pl-proto-doc-title" x-text="docTypes[typeKey].label"></h2>
                            </div>
                            <span
                                class="ui-badge ui-badge-sm shrink-0"
                                :class="company.documents[typeKey].status === 'Completed' ? 'ui-badge-resolved' : 'ui-badge-pending'"
                            >
                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                <span x-text="company.documents[typeKey].status"></span>
                            </span>
                        </div>

                        {{-- File Unavailable Recovery Warning (SPEC-004 Decision #12) --}}
                        <template x-if="company.documents[typeKey].status === 'Completed' && company.documents[typeKey].file_available === false">
                            <x-ui.alert variant="error" title="File unavailable">
                                Recorded completion is preserved, but the stored file cannot be retrieved. Downloads are blocked until a replacement version is uploaded.
                            </x-ui.alert>
                        </template>

                        {{-- Current Document Box --}}
                        <template x-if="currentDoc(typeKey)">
                            <div class="pl-proto-doc-filebox">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="ui-badge ui-badge-info ui-badge-sm pl-proto-num" x-text="`v${currentDoc(typeKey).version} Current`"></span>
                                    <span class="text-[11px] text-[var(--ui-ink-subtle)]" x-text="currentDoc(typeKey).file_size"></span>
                                </div>

                                <div class="pl-proto-filename" x-text="currentDoc(typeKey).file_name"></div>

                                <dl class="pl-proto-meta-dl">
                                    <div class="pl-proto-meta-row" x-show="currentDoc(typeKey).label">
                                        <dt>Label:</dt>
                                        <dd x-text="currentDoc(typeKey).label"></dd>
                                    </div>
                                    <div class="pl-proto-meta-row" x-show="currentDoc(typeKey).reference_number">
                                        <dt>Ref #:</dt>
                                        <dd class="font-mono text-[11.5px]" x-text="currentDoc(typeKey).reference_number"></dd>
                                    </div>
                                    <div class="pl-proto-meta-row" x-show="currentDoc(typeKey).filing_date">
                                        <dt>Filing / Issue Date:</dt>
                                        <dd x-text="formatDate(currentDoc(typeKey).filing_date)"></dd>
                                    </div>
                                    <div class="pl-proto-meta-row" x-show="currentDoc(typeKey).reporting_year">
                                        <dt>Reporting Year:</dt>
                                        <dd x-text="currentDoc(typeKey).reporting_year"></dd>
                                    </div>
                                    <div class="pl-proto-meta-row">
                                        <dt>Uploaded:</dt>
                                        <dd x-text="`${currentDoc(typeKey).uploaded_at} Ã‚Â· ${currentDoc(typeKey).uploaded_by}`"></dd>
                                    </div>
                                </dl>
                            </div>
                        </template>

                        {{-- Missing Document State --}}
                        <template x-if="!currentDoc(typeKey)">
                            <div class="rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-[var(--ui-surface-subtle)] p-4 text-xs text-[var(--ui-ink-muted)]">
                                <p class="font-bold text-[var(--ui-ink-strong)]">No document uploaded yet</p>
                                <p class="mt-1">Upload the current verified file so DND can download it for distributor application packages.</p>
                            </div>
                        </template>

                        <p class="text-[11.5px] leading-relaxed text-[var(--ui-ink-subtle)]" x-text="docTypes[typeKey].scope_note"></p>
                    </div>

                    <div class="pl-proto-card-footer">
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="company.is_active">
                                <button
                                    type="button"
                                    class="ui-btn ui-btn-sm"
                                    :class="company.documents[typeKey].status !== 'Completed' || company.documents[typeKey].file_available === false ? 'ui-btn-primary' : 'ui-btn-secondary'"
                                    @click="openUploadModal(typeKey)"
                                >
                                    <span class="ui-btn-icon" aria-hidden="true"><x-icons.upload width="14" height="14" /></span>
                                    <span
                                        class="ui-btn-label"
                                        x-text="company.documents[typeKey].current_version > 0 ? 'Replace Version' : 'Upload Document'"
                                    ></span>
                                </button>
                            </template>
                            <template x-if="!company.is_active">
                                <span class="text-xs font-semibold text-[var(--ui-ink-subtle)]">Read-only archive</span>
                            </template>

                            <template x-if="currentDoc(typeKey)">
                                <button
                                    type="button"
                                    class="ui-btn ui-btn-secondary ui-btn-sm"
                                    :disabled="company.documents[typeKey].file_available === false"
                                    :title="company.documents[typeKey].file_available === false ? 'Download blocked while file is unavailable' : 'Preview current document'"
                                    @click="previewVersion(typeKey, currentDoc(typeKey))"
                                >
                                    <span class="ui-btn-icon" aria-hidden="true"><x-icons.download width="14" height="14" /></span>
                                    <span class="ui-btn-label">View / Download</span>
                                </button>
                            </template>
                        </div>

                        <button
                            type="button"
                            class="dd-inline-action-link"
                            x-show="(company.documents[typeKey].versions || []).length > 0"
                            @click="openHistoryModal(typeKey)"
                        >
                            <span x-text="`History (${(company.documents[typeKey].versions || []).length})`"></span>
                        </button>
                    </div>
                </article>
            </template>
        </section>

        {{-- PL-P11 Ã¢â‚¬â€ Corporate Document Upload / Replacement Modal --}}
        <x-ui.dialog
            id="plCorpUploadDialog"
            eyebrow="COMPANY DOCUMENTS"
            title="Upload / Replace Corporate Document"
            size="lg"
        >
            <x-slot:icon>
                <x-icons.upload width="20" height="20" />
            </x-slot:icon>

            <form @submit.prevent="submitUpload('complete')" class="grid gap-4">
                {{-- Read-only Context Banner --}}
                <div class="grid gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs sm:grid-cols-2">
                    <div>
                        <span class="font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Legal Company</span>
                        <p class="mt-0.5 font-bold text-[var(--ui-ink-strong)]" x-text="company.legal_name"></p>
                    </div>
                    <div>
                        <span class="font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Document Type</span>
                        <p class="mt-0.5 font-bold text-[var(--ui-ink-strong)]" x-text="docTypes[uploadModal.docTypeKey]?.label"></p>
                    </div>
                </div>

                {{-- Current Active Version Notice (when replacing) --}}
                <template x-if="currentDoc(uploadModal.docTypeKey)">
                    <div class="rounded-lg border border-[var(--ui-status-review-border)] bg-[var(--ui-cobalt-soft)] p-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <strong class="text-[var(--ui-ink-strong)]">
                                Replacing Current Version (v<span x-text="currentDoc(uploadModal.docTypeKey).version"></span>)
                            </strong>
                            <span class="text-[var(--ui-ink-muted)]">Prior version remains preserved for DND history</span>
                        </div>
                        <p class="mt-1 pl-proto-filename" x-text="currentDoc(uploadModal.docTypeKey).file_name"></p>
                    </div>
                </template>

                {{-- General / Upload Failure / Stale Conflict Alert --}}
                <template x-if="uploadModal.errorGeneral">
                    <div class="ui-alert ui-alert-error" role="alert">
                        <div class="ui-alert-content">
                            <strong class="ui-alert-title" x-text="uploadModal.staleConflict ? 'Version Conflict Detected' : 'Upload Could Not Be Completed'"></strong>
                            <p class="m-0" x-text="uploadModal.errorGeneral"></p>
                        </div>
                    </div>
                </template>

                {{-- Interactive Dropzone --}}
                <div class="ui-field">
                    <div class="dd-field-label-row">
                        <label for="pl-corp-file-input" class="ui-field-label">
                            <span>Document File (PDF, JPG, PNG Ã¢â‚¬â€ max 10 MB)</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                        </label>
                        <button type="button" class="dd-inline-action-link" @click="attachSampleMockFile()">
                            <x-icons.paperclip width="12" height="12" />
                            <span>Attach Sample Mock PDF</span>
                        </button>
                    </div>

                    <label
                        for="pl-corp-file-input"
                        class="pl-proto-dropzone"
                        :class="{
                            'is-dragover': uploadModal.isDragover,
                            'has-file': Boolean(uploadModal.fileName),
                            'is-invalid': Boolean(uploadModal.errorFile),
                        }"
                        @dragover.prevent="uploadModal.isDragover = true"
                        @dragleave.prevent="uploadModal.isDragover = false"
                        @drop.prevent="handleFileSelect($event)"
                    >
                        <input
                            id="pl-corp-file-input"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            @change="handleFileSelect($event)"
                        >
                        <span class="text-[var(--ui-cobalt-600)]" aria-hidden="true">
                            <span x-show="!uploadModal.fileName"><x-icons.upload width="22" height="22" /></span>
                            <span x-show="Boolean(uploadModal.fileName)" class="text-[var(--ui-status-done)]" x-cloak><x-icons.circle-check width="22" height="22" /></span>
                        </span>
                        <span class="text-sm font-bold text-[var(--ui-ink-strong)]" x-text="uploadModal.fileName ? 'File selected Ã¢â‚¬â€ click or drop to swap' : 'Drag and drop file here, or click to browse'"></span>
                        <span class="text-xs text-[var(--ui-ink-muted)]">Accepted: PDF, JPG, PNG up to 10 MB Ã‚Â· Stored privately in production</span>
                    </label>

                    <div class="dd-dropzone-file-row mt-2" x-show="Boolean(uploadModal.fileName)" x-cloak>
                        <div class="flex min-w-0 items-center gap-2 text-xs font-semibold text-[var(--ui-ink-strong)]">
                            <x-icons.paperclip width="14" height="14" />
                            <span class="truncate" x-text="uploadModal.fileName"></span>
                            <span class="text-[var(--ui-ink-subtle)]" x-text="`(${uploadModal.fileSize})`"></span>
                        </div>
                        <button type="button" class="dd-dropzone-remove" @click="clearSelectedFile()">Remove</button>
                    </div>

                    <p class="ui-field-error" role="alert" x-show="Boolean(uploadModal.errorFile)" x-text="uploadModal.errorFile" x-cloak></p>
                </div>

                {{-- Optional Metadata Fields (per SPEC-004 Decision #8: only the file is mandatory) --}}
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="ui-field sm:col-span-2">
                        <label for="pl-corp-label" class="ui-field-label">Version Label <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional Ã¢â‚¬â€ auto-generated if blank)</span></label>
                        <x-ui.input
                            id="pl-corp-label"
                            type="text"
                            maxlength="200"
                            x-model="uploadModal.docLabel"
                            x-bind:placeholder="uploadModal.defaultLabelPlaceholder"
                        />
                    </div>

                    <div class="ui-field">
                        <label for="pl-corp-ref" class="ui-field-label">Document / Registration Number <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional)</span></label>
                        <x-ui.input
                            id="pl-corp-ref"
                            type="text"
                            maxlength="120"
                            x-model="uploadModal.referenceNumber"
                            placeholder="Exact identifier (leading zeros preserved)"
                        />
                    </div>

                    <div class="ui-field">
                        <label for="pl-corp-date" class="ui-field-label">Filing / Issue Date <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional)</span></label>
                        <x-ui.input
                            id="pl-corp-date"
                            type="date"
                            x-model="uploadModal.filingDate"
                        />
                    </div>

                    <div class="ui-field sm:col-span-2" x-show="docTypes[uploadModal.docTypeKey]?.has_reporting_year" x-cloak>
                        <label for="pl-corp-year" class="ui-field-label">GIS Reporting Year <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional Ã¢â‚¬â€ no annual expiry deadline enforced)</span></label>
                        <x-ui.input
                            id="pl-corp-year"
                            type="text"
                            maxlength="10"
                            x-model="uploadModal.reportingYear"
                            placeholder="e.g. 2026"
                        />
                    </div>

                    <div class="ui-field sm:col-span-2">
                        <label for="pl-corp-remarks" class="ui-field-label">Remarks <span class="font-normal text-[var(--ui-ink-subtle)]">(Optional)</span></label>
                        <x-ui.textarea
                            id="pl-corp-remarks"
                            rows="2"
                            x-model="uploadModal.remarks"
                            placeholder="Optional context for Permits & Licenses or DND reviewers"
                        />
                    </div>
                </div>

                {{-- Reviewer Error-State Simulator --}}
                <details class="pl-proto-sim-details">
                    <summary>Prototype Edge-Case Simulator (for UX &amp; Codex error-state review)</summary>
                    <div class="mt-2 flex flex-wrap gap-4">
                        <label class="inline-flex items-center gap-1.5">
                            <input type="checkbox" x-model="uploadModal.simulateFailure" class="rounded border-slate-400">
                            <span>Simulate upload storage failure</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5">
                            <input type="checkbox" x-model="uploadModal.simulateStale" class="rounded border-slate-400">
                            <span>Simulate stale concurrent version conflict</span>
                        </label>
                    </div>
                </details>

                <div class="ui-dialog-footer -mx-[22px] -mb-[18px] mt-2">
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="button" variant="secondary" @click="submitUpload('draft')">
                        Save Draft (Pending)
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary">
                        <x-slot:icon><x-icons.upload width="15" height="15" /></x-slot:icon>
                        <span>Upload &amp; Mark Completed</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.dialog>

        {{-- Version History Dialog --}}
        <x-ui.dialog
            id="plCorpHistoryDialog"
            eyebrow="IMMUTABLE VERSION HISTORY"
            title="Corporate Document Versions"
            size="md"
        >
            <x-slot:icon><x-icons.clock width="20" height="20" /></x-slot:icon>

            <div class="grid gap-3">
                <p class="text-xs text-[var(--ui-ink-muted)]">
                    Showing all recorded versions of <strong class="text-[var(--ui-ink-strong)]" x-text="docTypes[historyModal.docTypeKey]?.label"></strong>. Historical versions remain pinned and read-only for prior DND submissions.
                </p>

                <template x-for="ver in (company.documents[historyModal.docTypeKey]?.versions || [])" :key="ver.version">
                    <div class="pl-proto-history-item" :class="{ 'is-current': ver.is_current }">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="ui-badge ui-badge-sm"
                                    :class="ver.is_current ? 'ui-badge-resolved' : 'ui-badge-neutral'"
                                    x-text="ver.is_current ? `v${ver.version} Ã‚Â· Current` : `v${ver.version} Ã‚Â· Historical`"
                                ></span>
                                <span class="text-xs font-bold text-[var(--ui-ink-strong)]" x-text="ver.label"></span>
                            </div>
                            <p class="mt-1 pl-proto-filename text-xs" x-text="ver.file_name"></p>
                            <p class="mt-0.5 text-[11px] text-[var(--ui-ink-subtle)]" x-text="`${ver.uploaded_at} Ã‚Â· ${ver.uploaded_by}`"></p>
                        </div>

                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="previewVersion(historyModal.docTypeKey, ver)"
                        >
                            View
                        </x-ui.button>
                    </div>
                </template>
            </div>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>

        {{-- DND Read-Only Handoff Preview Dialog --}}
        <x-ui.dialog
            id="plDndHandoffDialog"
            eyebrow="CROSS-DEPARTMENT HANDOFF PREVIEW"
            title="DND Read-Only Corporate Evidence View"
            description="Illustrates what DND sees when selecting this legal company in Dealer Development. DND can download current and historical versions but cannot upload or modify them."
            size="md"
            variant="info"
        >
            <x-slot:icon><x-icons.eye width="20" height="20" /></x-slot:icon>

            <div class="grid gap-2.5">
                <template x-for="typeKey in ['vat_2303', 'sec_registration', 'gis']" :key="`dnd-${typeKey}`">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-extrabold text-[var(--ui-ink-strong)]" x-text="docTypes[typeKey].label"></p>
                            <p
                                class="mt-0.5 text-xs text-[var(--ui-ink-muted)] truncate"
                                x-text="currentDoc(typeKey) ? `v${currentDoc(typeKey).version} Ã‚Â· ${currentDoc(typeKey).file_name}` : 'Waiting for Permits & Licenses upload'"
                            ></p>
                        </div>

                        <div class="flex items-center gap-2">
                            <template x-if="company.documents[typeKey].status === 'Completed' && company.documents[typeKey].file_available === false">
                                <x-ui.badge variant="danger" size="sm">File unavailable</x-ui.badge>
                            </template>
                            <template x-if="company.documents[typeKey].status === 'Completed' && company.documents[typeKey].file_available !== false">
                                <x-ui.button type="button" variant="secondary" size="sm" @click="previewVersion(typeKey, currentDoc(typeKey))">
                                    <x-slot:icon><x-icons.download width="13" height="13" /></x-slot:icon>
                                    <span>Download</span>
                                </x-ui.button>
                            </template>
                            <template x-if="company.documents[typeKey].status !== 'Completed'">
                                <x-ui.badge variant="pending" size="sm">Pending</x-ui.badge>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close>Close Preview</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    </div>
</x-app-layout>
