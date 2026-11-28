@php
    $protoConfig = [
        'dataset' => $prototypeData,
        'renewalKey' => $renewalKey,
        'startDealerKey' => $startDealerKey,
        'startReqKey' => $startReqKey,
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
        <h1 class="gateway-topbar-title">Manage Permit Renewal</h1>
    </x-slot:topbar-header>

    <div
        class="pl-proto-page"
        x-data="plRenewalDetail(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        <div class="pl-proto-nav-row">
            <x-ui.button :href="$backUrl" variant="secondary" size="sm">
                &larr; Back to Renewals
            </x-ui.button>

            <template x-if="dealer">
                <a
                    :href="`/permits-licenses/dealer-compliance/${encodeURIComponent(dealer.key)}`"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                >
                    <span class="ui-btn-label">Open Dealership Compliance</span>
                </a>
            </template>
        </div>

        <template x-if="renewal && dealer">
            <div class="grid gap-4">
                {{-- Header Context Panel --}}
                <x-ui.panel>
                    <x-slot:header>
                        <div class="ui-panel-heading">
                            <span class="ui-panel-icon" aria-hidden="true"><x-icons.clock width="17" height="17" /></span>
                            <div class="min-w-0 flex-1">
                                <h2 class="ui-panel-title" x-text="`${renewal.permit_label} Ã¢â‚¬â€ ${dealer.dealer_name}`"></h2>
                                <p class="ui-panel-subtitle" x-text="`${dealer.company_name} Ã‚Â· ${dealer.city}, ${dealer.region}`"></p>
                            </div>
                        </div>
                    </x-slot:header>
                    <x-slot:actions>
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="renewal.status === 'Completed' ? 'ui-badge-resolved' : 'ui-badge-info'"
                        >
                            <span class="ui-badge-dot" aria-hidden="true"></span>
                            <span x-text="renewal.status === 'Completed' ? 'Renewal Completed' : 'Renewal Draft (Pending)'"></span>
                        </span>
                    </x-slot:actions>

                    <div class="pl-proto-bp-grid">
                        {{-- Left Column: Read-Only Current Issued Record + Applicable Prerequisites --}}
                        <div class="grid gap-4">
                            <div class="pl-proto-subcard">
                                <div class="pl-proto-subcard-head">
                                    <h3 class="pl-proto-subcard-title">Current Issued Record (Read-Only)</h3>
                                    <span
                                        class="ui-badge ui-badge-sm pl-proto-num"
                                        :class="{
                                            'ui-badge-denied': currentValidity.badgeVariant === 'danger',
                                            'ui-badge-in-progress': currentValidity.badgeVariant === 'in-progress',
                                            'ui-badge-resolved': currentValidity.badgeVariant === 'resolved',
                                            'ui-badge-neutral': currentValidity.badgeVariant === 'neutral',
                                        }"
                                        x-text="currentValidity.label"
                                    ></span>
                                </div>

                                <p class="m-0 text-xs text-[var(--ui-ink-muted)]">
                                    Preserved untouched during renewal preparation. Completing this renewal moves this record to read-only history and activates the newly issued permit.
                                </p>

                                <dl class="grid gap-2.5 text-xs sm:grid-cols-2">
                                    <div>
                                        <dt class="font-bold text-[var(--ui-ink-subtle)]">Current Number</dt>
                                        <dd class="mt-0.5 font-mono font-bold text-[var(--ui-ink-strong)]" x-text="renewal.current_number"></dd>
                                    </div>
                                    <div>
                                        <dt class="font-bold text-[var(--ui-ink-subtle)]">Current Validity Date</dt>
                                        <dd class="mt-0.5 font-semibold text-[var(--ui-ink)]" x-text="formatDate(renewal.current_validity_date)"></dd>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <dt class="font-bold text-[var(--ui-ink-subtle)]">Current Evidence File</dt>
                                        <dd class="mt-0.5 pl-proto-filename text-xs" x-text="renewal.current_file_name || 'Not attached'"></dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="pl-proto-subcard">
                                <h3 class="pl-proto-subcard-title">Applicable Renewal Prerequisites</h3>
                                <div class="divide-y divide-[var(--ui-divider)] rounded-lg border border-[var(--ui-border)] bg-white px-3">
                                    <template x-for="(pre, idx) in (renewal.prerequisites || [])" :key="idx">
                                        <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-xs">
                                            <div>
                                                <p class="font-bold text-[var(--ui-ink-strong)]" x-text="pre.label"></p>
                                                <p class="text-[11px] text-[var(--ui-ink-subtle)]" x-text="`Owner: ${pre.owner}`"></p>
                                            </div>
                                            <span
                                                class="ui-badge ui-badge-sm"
                                                :class="pre.status === 'Pending' ? 'ui-badge-in-progress' : 'ui-badge-resolved'"
                                                x-text="pre.status"
                                            ></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        {{-- Right Column: New Issued Permit Form --}}
                        <div class="pl-proto-subcard bg-white">
                            <div class="pl-proto-subcard-head">
                                <h3 class="pl-proto-subcard-title">New Issued Permit / Policy Details</h3>
                                <span class="text-[11px] text-[var(--ui-ink-subtle)]" x-text="`Started ${renewal.started_at}`"></span>
                            </div>

                            <template x-if="renewal.status === 'Completed'">
                                <div class="grid gap-3">
                                    <x-ui.alert variant="success" title="Renewal Completed">
                                        The new permit is now active on the dealership record and the previous issuance is preserved in Permit History.
                                    </x-ui.alert>
                                    <dl class="grid gap-2.5 text-xs sm:grid-cols-2">
                                        <div>
                                            <dt class="font-bold text-[var(--ui-ink-subtle)]">New Number</dt>
                                            <dd class="mt-0.5 font-mono font-bold text-[var(--ui-ink-strong)]" x-text="renewal.draft_number"></dd>
                                        </div>
                                        <div>
                                            <dt class="font-bold text-[var(--ui-ink-subtle)]">New Validity Date</dt>
                                            <dd class="mt-0.5 font-semibold text-[var(--ui-ink)]" x-text="formatDate(renewal.draft_validity_date)"></dd>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <dt class="font-bold text-[var(--ui-ink-subtle)]">Uploaded Evidence</dt>
                                            <dd class="mt-0.5 pl-proto-filename text-xs" x-text="renewal.draft_file_name"></dd>
                                        </div>
                                    </dl>
                                </div>
                            </template>

                            <template x-if="renewal.status !== 'Completed'">
                                <form @submit.prevent="saveRenewal('complete')" class="grid gap-4">
                                    <template x-if="form.generalError">
                                        <div class="ui-alert ui-alert-error" role="alert">
                                            <div class="ui-alert-content">
                                                <strong class="ui-alert-title">Incomplete Renewal</strong>
                                                <p class="m-0" x-text="form.generalError"></p>
                                            </div>
                                        </div>
                                    </template>

                                    <div class="ui-field">
                                        <label for="pl-rnw-new-num" class="ui-field-label">
                                            <span>New Permit / Certificate / Policy Number</span>
                                            <span class="ui-field-required" aria-hidden="true">*</span>
                                        </label>
                                        <x-ui.input
                                            id="pl-rnw-new-num"
                                            type="text"
                                            x-model="form.number"
                                            placeholder="Enter newly issued official reference number"
                                        />
                                        <p class="ui-field-error" role="alert" x-show="form.errors.number" x-text="form.errors.number" x-cloak></p>
                                    </div>

                                    <div class="ui-field">
                                        <label for="pl-rnw-new-date" class="ui-field-label">
                                            <span>New Validity / Expiry Date</span>
                                            <span class="ui-field-required" aria-hidden="true">*</span>
                                        </label>
                                        <x-ui.input id="pl-rnw-new-date" type="date" x-model="form.validityDate" />
                                        <p class="ui-field-error" role="alert" x-show="form.errors.validityDate" x-text="form.errors.validityDate" x-cloak></p>
                                    </div>

                                    <div class="ui-field">
                                        <div class="dd-field-label-row">
                                            <label for="pl-renewal-file-input" class="ui-field-label">
                                                <span>Newly Issued Document File (PDF, JPG, PNG Ã¢â‚¬â€ max 10 MB)</span>
                                                <span class="ui-field-required" aria-hidden="true">*</span>
                                            </label>
                                            <button type="button" class="dd-inline-action-link" @click="attachSampleRenewalMockFile()">
                                                <x-icons.paperclip width="12" height="12" />
                                                <span>Attach Sample Mock PDF</span>
                                            </button>
                                        </div>
                                        <label for="pl-renewal-file-input" class="pl-proto-dropzone" :class="{ 'has-file': Boolean(form.fileName), 'is-invalid': Boolean(form.errors.file) }">
                                            <input id="pl-renewal-file-input" type="file" accept=".pdf,.jpg,.jpeg,.png" @change="handleFile($event)">
                                            <span class="text-xs font-bold text-[var(--ui-ink-strong)]" x-text="form.fileName ? 'File attached Ã¢â‚¬â€ click to replace' : 'Drop or browse newly issued scan'"></span>
                                            <span class="text-[11px] text-[var(--ui-ink-muted)]">Existing active file is never overwritten until Complete Renewal</span>
                                        </label>

                                        <div class="dd-dropzone-file-row mt-2" x-show="Boolean(form.fileName)" x-cloak>
                                            <div class="flex min-w-0 items-center gap-2 text-xs font-semibold text-[var(--ui-ink-strong)]">
                                                <x-icons.paperclip width="14" height="14" />
                                                <span class="truncate" x-text="form.fileName"></span>
                                            </div>
                                            <button type="button" class="dd-dropzone-remove" @click="clearFile()">Remove</button>
                                        </div>
                                        <p class="ui-field-error" role="alert" x-show="form.errors.file" x-text="form.errors.file" x-cloak></p>
                                    </div>

                                    <div class="ui-field">
                                        <label for="pl-rnw-remarks" class="ui-field-label">Renewal Preparation Remarks</label>
                                        <x-ui.textarea id="pl-rnw-remarks" rows="3" x-model="form.remarks" placeholder="Inspection dates, LGU follow-up, or broker endorsement notes" />
                                    </div>

                                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-[var(--ui-divider)] pt-3">
                                        <x-ui.button type="button" variant="secondary" @click="saveRenewal('draft')">
                                            <x-slot:icon><x-icons.save width="14" height="14" /></x-slot:icon>
                                            <span>Save Pending Draft</span>
                                        </x-ui.button>
                                        <x-ui.button type="submit" variant="primary">
                                            <x-slot:icon><x-icons.check width="14" height="14" /></x-slot:icon>
                                            <span>Complete Renewal</span>
                                        </x-ui.button>
                                    </div>
                                </form>
                            </template>
                        </div>
                    </div>
                </x-ui.panel>
            </div>
        </template>
    </div>
</x-app-layout>
