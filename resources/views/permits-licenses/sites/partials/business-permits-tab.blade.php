<div class="grid gap-4">
    {{-- Green Gate Readiness & Start New / Renewal Panel --}}
    <x-ui.panel title="Start Business Permit Application" subtitle="Renewals automatically reuse still-valid site documents. Expired or unresolved prerequisites block starting.">
        <x-slot:icon><x-icons.shield width="17" height="17" /></x-slot:icon>

        @if ($startBpErrors->any())
            <x-ui.alert variant="error" title="Cannot Start Application" :messages="$startBpErrors->all()" class="mb-4" />
        @endif

        @if (! $evaluation['ready_for_business_permit'])
            <x-ui.alert variant="warning" title="Green Prerequisite Gate Blocked ({{ $evaluation['blocking_count'] }} item(s))">
                <ul class="ui-alert-list mt-1">
                    @foreach ($evaluation['blocking_reasons'] as $blocker)
                        <li>
                            <a class="font-semibold underline" href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'prerequisites']) }}#prereq-{{ $blocker['key'] }}">
                                {{ $blocker['label'] }}
                            </a>
                            — {{ $blocker['reason'] }}
                        </li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @else
            <x-ui.alert variant="success" title="Green Prerequisite Gate Cleared" class="mb-4">
                All {{ $evaluation['total_count'] }} green prerequisites are resolved (valid and address-verified, or explicitly marked Not Applicable with recorded reasons).
            </x-ui.alert>

            <form method="POST" action="{{ route('permits-licenses.sites.business-permits.store', $site) }}" class="grid gap-4 sm:grid-cols-3 items-end">
                @csrf
                <x-ui.field label="Application Type" for="bp_application_type" required>
                    <x-ui.select id="bp_application_type" name="application_type" required>
                        @foreach (\App\Models\BusinessPermitApplication::TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(old('application_type', $site->businessPermitApplications->isEmpty() ? 'new' : 'renewal') === $key)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Permit Year" for="bp_permit_year" required>
                    <x-ui.input id="bp_permit_year" type="number" name="permit_year" :value="old('permit_year', $currentYear)" min="2020" max="2100" required />
                </x-ui.field>

                <div>
                    <x-ui.button type="submit" variant="primary">
                        Start Business Permit Application
                    </x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.panel>

    {{-- Applications List --}}
    @forelse ($site->businessPermitApplications as $application)
        @php
            $statusVariant = match ($application->status) {
                \App\Models\BusinessPermitApplication::STATUS_ISSUED => 'resolved',
                \App\Models\BusinessPermitApplication::STATUS_LGU_CORRECTION => 'danger',
                \App\Models\BusinessPermitApplication::STATUS_SUBMITTED => 'info',
                default => 'in-progress',
            };
            $defaultDec31 = sprintf('%04d-12-31', $application->permit_year);
        @endphp

        <x-ui.panel
            :title="$application->application_reference.' — '.(\App\Models\BusinessPermitApplication::TYPES[$application->application_type] ?? $application->application_type).' ('.$application->permit_year.')'"
            :subtitle="'Started '.($application->started_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? '').' by '.($application->starter?->name ?? 'System')"
        >
            <x-slot:icon><x-icons.scroll-text width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <x-ui.badge :variant="$statusVariant" size="sm" :dot="true">
                    {{ \App\Models\BusinessPermitApplication::STATUSES[$application->status] ?? $application->status }}
                </x-ui.badge>
                @if ($application->isIssued())
                    <x-ui.badge :variant="$application->isLtoBusinessPermitReady() ? 'resolved' : 'in-progress'" size="sm">
                        {{ $application->isLtoBusinessPermitReady() ? 'LTO Ready' : 'LTO Pending (Need Valid Permit + Receipt + CTC)' }}
                    </x-ui.badge>
                @endif
            </x-slot:actions>

            <div class="grid gap-4">
                {{-- Stage 1: Preparing or LGU Correction -> Submit / Resubmit --}}
                @if (in_array($application->status, [\App\Models\BusinessPermitApplication::STATUS_PREPARING, \App\Models\BusinessPermitApplication::STATUS_LGU_CORRECTION], true))
                    @if (! $evaluation['ready_for_business_permit'])
                        <x-ui.alert variant="warning" title="Submission Blocked (Application Retained)">
                            One or more prerequisites are currently expired or unresolved. Replace or resolve them in the Prerequisites tab to unlock submission.
                        </x-ui.alert>
                    @endif

                    <form method="POST" action="{{ route('permits-licenses.sites.business-permits.submit', [$site, $application]) }}" class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-4 sm:grid-cols-3 items-end">
                        @csrf
                        <x-ui.field label="LGU Reference / Tracking Number" for="lgu_ref_{{ $application->id }}">
                            <x-ui.input id="lgu_ref_{{ $application->id }}" name="lgu_reference_number" placeholder="Optional LGU stub or tracking #" />
                        </x-ui.field>

                        <x-ui.field label="Submission Notes" for="sub_notes_{{ $application->id }}">
                            <x-ui.input id="sub_notes_{{ $application->id }}" name="submission_notes" placeholder="Optional filing remarks" />
                        </x-ui.field>

                        <div>
                            <x-ui.button type="submit" variant="primary" :disabled="! $evaluation['ready_for_business_permit']">
                                {{ $application->status === \App\Models\BusinessPermitApplication::STATUS_LGU_CORRECTION ? 'Record LGU Resubmission' : 'Record Submission to LGU' }}
                            </x-ui.button>
                        </div>
                    </form>
                @endif

                {{-- Stage 2: Submitted -> Flag LGU Correction OR Record Issuance --}}
                @if ($application->status === \App\Models\BusinessPermitApplication::STATUS_SUBMITTED)
                    <div class="grid gap-4 lg:grid-cols-2">
                        {{-- Record Issuance --}}
                        <form
                            method="POST"
                            action="{{ route('permits-licenses.sites.business-permits.issue', [$site, $application]) }}"
                            enctype="multipart/form-data"
                            class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-4"
                            x-data="{ defaultExpiry: @js($defaultDec31), printedExpiry: @js($defaultDec31) }"
                        >
                            @csrf
                            <h4 class="text-sm font-bold text-[var(--ui-ink-strong)]">Record Issued Business Permit</h4>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-ui.field label="Issued Permit Number" for="issue_num_{{ $application->id }}" required>
                                    <x-ui.input id="issue_num_{{ $application->id }}" name="issued_permit_number" required maxlength="120" />
                                </x-ui.field>

                                <x-ui.field label="Issued Date" for="issue_date_{{ $application->id }}" required>
                                    <x-ui.input id="issue_date_{{ $application->id }}" type="date" name="issued_date" required :value="now('Asia/Manila')->toDateString()" />
                                </x-ui.field>
                            </div>

                            <x-ui.field label="Printed Expiry Date (Defaults to Dec 31, {{ $application->permit_year }})" for="issue_exp_{{ $application->id }}">
                                <x-ui.input id="issue_exp_{{ $application->id }}" type="date" name="printed_expiry_date" x-model="printedExpiry" />
                            </x-ui.field>

                            <label class="flex items-start gap-2 rounded border border-amber-300 bg-amber-50 p-2.5 text-xs text-amber-900" x-show="printedExpiry && printedExpiry !== defaultExpiry" x-cloak>
                                <input type="checkbox" name="expiry_override_confirmed" value="1" class="mt-0.5 rounded border-amber-600">
                                <span>Printed expiry date differs from December 31, {{ $application->permit_year }}. I confirm the printed date is authoritative for validity checks.</span>
                            </label>

                            <x-ui.field label="Printed Site Address on Business Permit" for="issue_addr_{{ $application->id }}" required>
                                <x-ui.textarea id="issue_addr_{{ $application->id }}" name="printed_address" :value="$site->lease_reference_address" required />
                            </x-ui.field>

                            <x-ui.field label="Issued Business Permit File (PDF/Image)" for="issue_file_{{ $application->id }}" required>
                                <x-ui.file-input id="issue_file_{{ $application->id }}" name="permit_file" accept=".pdf,.jpg,.jpeg,.png" required />
                            </x-ui.field>

                            <div>
                                <x-ui.button type="submit" variant="primary">Record Issuance</x-ui.button>
                            </div>
                        </form>

                        {{-- Flag LGU Correction --}}
                        <form
                            method="POST"
                            action="{{ route('permits-licenses.sites.business-permits.lgu-correction', [$site, $application]) }}"
                            class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-4 content-start"
                        >
                            @csrf
                            <h4 class="text-sm font-bold text-[var(--ui-ink-strong)]">Log LGU Correction Request</h4>
                            <p class="text-xs text-[var(--ui-ink-muted)]">Keeps this application open and preserves prior submission history so resubmissions stay grouped together.</p>

                            <x-ui.field label="LGU Correction Notes" for="corr_notes_{{ $application->id }}" required>
                                <x-ui.textarea id="corr_notes_{{ $application->id }}" name="lgu_correction_notes" required minlength="5" placeholder="Describe the deficiencies or revisions requested by the LGU." />
                            </x-ui.field>

                            <div>
                                <x-ui.button type="submit" variant="soft-danger">Flag LGU Correction Required</x-ui.button>
                            </div>
                        </form>
                    </div>
                @endif

                {{-- Stage 3: Issued -> Permit Details + Separate Receipt & CTC Tracking --}}
                @if ($application->isIssued())
                    <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-4 grid gap-3 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <dl class="flex flex-wrap gap-x-6 gap-y-2 text-xs">
                                <div><dt class="font-bold text-[var(--ui-ink-subtle)]">Permit #</dt><dd class="font-semibold text-[var(--ui-ink-strong)]">{{ $application->issued_permit_number }}</dd></div>
                                <div><dt class="font-bold text-[var(--ui-ink-subtle)]">Issued</dt><dd>{{ $application->issued_date?->format('M d, Y') }}</dd></div>
                                <div><dt class="font-bold text-[var(--ui-ink-subtle)]">Confirmed Validity</dt><dd class="font-semibold">{{ $application->confirmed_expiry_date?->format('M d, Y') }}{{ $application->expiry_override_confirmed ? ' (Custom date confirmed)' : '' }}</dd></div>
                            </dl>

                            @if ($application->permit_file_path)
                                <x-ui.button :href="route('permits-licenses.sites.business-permits.download', [$site, $application, 'permit'])" variant="secondary" size="sm">
                                    Download Permit
                                </x-ui.button>
                            @endif
                        </div>

                        <div class="border-t border-[var(--ui-divider)] pt-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div>
                                <x-ui.badge :variant="$application->isAddressCleared() ? 'resolved' : 'danger'" size="sm">
                                    {{ ucwords(str_replace('_', ' ', $application->address_check_status)) }}
                                </x-ui.badge>
                                <span class="ml-1 text-[var(--ui-ink-muted)]">{{ $application->printed_address }}</span>
                                @if ($application->address_check_status === \App\Models\SitePermit::ADDRESS_CONFIRMED_SAME_SITE)
                                    <p class="mt-1 text-[var(--ui-ink)]"><strong>Same-site review:</strong> {{ $application->address_review_reason }} ({{ $application->addressReviewer?->name }})</p>
                                @endif
                            </div>

                            @if ($application->address_check_status === \App\Models\SitePermit::ADDRESS_MATERIAL_MISMATCH)
                                <x-ui.button
                                    type="button"
                                    variant="primary"
                                    size="sm"
                                    @click="openConfirmAddress(@js(route('permits-licenses.sites.business-permits.confirm-address', [$site, $application])), 'Issued Business Permit ' + @js($application->issued_permit_number), @js($application->printed_address))"
                                >
                                    Confirm Same Site
                                </x-ui.button>
                            @endif
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        {{-- Separate Official Receipt Card --}}
                        <form method="POST" action="{{ route('permits-licenses.sites.business-permits.receipt', [$site, $application]) }}" enctype="multipart/form-data" class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-white p-4">
                            @csrf
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-bold text-[var(--ui-ink-strong)]">Official Receipt</h4>
                                <x-ui.badge :variant="$application->hasReceipt() ? 'resolved' : 'pending'" size="sm">
                                    {{ $application->hasReceipt() ? 'Recorded' : 'Pending' }}
                                </x-ui.badge>
                            </div>

                            @if ($application->hasReceipt())
                                <p class="text-xs text-[var(--ui-ink)]">
                                    <strong>OR #:</strong> {{ $application->receipt_number }} · {{ $application->receipt_original_file_name }}
                                </p>
                                <div>
                                    <x-ui.button :href="route('permits-licenses.sites.business-permits.download', [$site, $application, 'receipt'])" variant="secondary" size="sm">
                                        Download Receipt
                                    </x-ui.button>
                                </div>
                            @endif

                            <x-ui.field label="Official Receipt Number" for="receipt_num_{{ $application->id }}" required>
                                <x-ui.input id="receipt_num_{{ $application->id }}" name="receipt_number" :value="$application->receipt_number" required maxlength="120" />
                            </x-ui.field>

                            <x-ui.field label="Upload Receipt File" for="receipt_file_{{ $application->id }}" required>
                                <x-ui.file-input id="receipt_file_{{ $application->id }}" name="receipt_file" accept=".pdf,.jpg,.jpeg,.png" required />
                            </x-ui.field>

                            <div>
                                <x-ui.button type="submit" variant="secondary" size="sm">
                                    {{ $application->hasReceipt() ? 'Replace Receipt' : 'Record Receipt' }}
                                </x-ui.button>
                            </div>
                        </form>

                        {{-- Separate CTC Card --}}
                        <form method="POST" action="{{ route('permits-licenses.sites.business-permits.ctc', [$site, $application]) }}" enctype="multipart/form-data" class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-white p-4">
                            @csrf
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-bold text-[var(--ui-ink-strong)]">Certified True Copy (CTC)</h4>
                                <x-ui.badge :variant="$application->hasCtc() ? 'resolved' : 'pending'" size="sm">
                                    {{ $application->hasCtc() ? 'Obtained' : 'Pending' }}
                                </x-ui.badge>
                            </div>

                            @if ($application->hasCtc())
                                <p class="text-xs text-[var(--ui-ink)]">
                                    <strong>CTC File:</strong> {{ $application->ctc_original_file_name }}
                                </p>
                                <div>
                                    <x-ui.button :href="route('permits-licenses.sites.business-permits.download', [$site, $application, 'ctc'])" variant="secondary" size="sm">
                                        Download CTC
                                    </x-ui.button>
                                </div>
                            @endif

                            <x-ui.field label="CTC Status" for="ctc_status_{{ $application->id }}" required>
                                <x-ui.select id="ctc_status_{{ $application->id }}" name="ctc_status" required>
                                    <option value="pending" @selected($application->ctc_status === 'pending')>Pending</option>
                                    <option value="obtained" @selected($application->ctc_status === 'obtained')>Obtained (Upload CTC File)</option>
                                </x-ui.select>
                            </x-ui.field>

                            <x-ui.field label="Upload CTC File (Required when Obtained)" for="ctc_file_{{ $application->id }}">
                                <x-ui.file-input id="ctc_file_{{ $application->id }}" name="ctc_file" accept=".pdf,.jpg,.jpeg,.png" />
                            </x-ui.field>

                            <div>
                                <x-ui.button type="submit" variant="secondary" size="sm">Update CTC Status</x-ui.button>
                            </div>
                        </form>
                    </div>
                @endif

                {{-- Immutable Submission & Resubmission History --}}
                @if ($application->submissions->isNotEmpty())
                    <div class="border-t border-[var(--ui-divider)] pt-3">
                        <h4 class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)] mb-2">
                            Submission &amp; LGU Resubmission History ({{ $application->submissions->count() }})
                        </h4>
                        <div class="space-y-2">
                            @foreach ($application->submissions as $sub)
                                <details class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs">
                                    <summary class="cursor-pointer font-semibold text-[var(--ui-ink-strong)]">
                                        Submission #{{ $sub->submission_number }} · {{ $sub->submitted_at->timezone('Asia/Manila')->format('M d, Y g:i A') }}
                                        by {{ $sub->submitter?->name ?? 'System' }}
                                        @if ($sub->lgu_reference_number)
                                            · LGU Ref: {{ $sub->lgu_reference_number }}
                                        @endif
                                    </summary>

                                    <div class="mt-2 space-y-2 border-t border-[var(--ui-divider)] pt-2">
                                        @if ($sub->submission_notes)
                                            <p><strong>Notes:</strong> {{ $sub->submission_notes }}</p>
                                        @endif
                                        @if ($sub->lgu_correction_notes)
                                            <p class="text-[var(--ui-crimson-600)]">
                                                <strong>LGU Correction Requested:</strong> {{ $sub->lgu_correction_notes }}
                                                ({{ $sub->correctionFlagger?->name }} · {{ $sub->lgu_correction_flagged_at?->timezone('Asia/Manila')->format('M d, Y g:i A') }})
                                            </p>
                                        @endif
                                        <p class="font-bold text-[var(--ui-ink-subtle)]">Preserved Checklist Snapshot:</p>
                                        <ul class="grid gap-1 sm:grid-cols-2">
                                            @foreach (($sub->checklist_snapshot['items'] ?? []) as $snapItem)
                                                <li class="rounded bg-white px-2 py-1 border border-[var(--ui-divider)]">
                                                    <span class="font-semibold">{{ $snapItem['label'] }}</span>:
                                                    {{ ucwords(str_replace('_', ' ', $snapItem['status'])) }}
                                                    @if (! empty($snapItem['permit']['permit_number']))
                                                        ({{ $snapItem['permit']['permit_number'] }} · v{{ $snapItem['permit']['version_number'] }})
                                                    @elseif (! empty($snapItem['dnd_file']))
                                                        <a href="{{ route('permits-licenses.sites.files.download', [$site, $snapItem['dnd_file']['id']]) }}" class="underline">{{ $snapItem['dnd_file']['original_file_name'] }}</a>
                                                    @elseif (! empty($snapItem['not_applicable_reason']))
                                                        — {{ $snapItem['not_applicable_reason'] }}
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </x-ui.panel>
    @empty
        <x-ui.panel title="No Business Permit Applications Yet">
            <p class="text-sm text-[var(--ui-ink-muted)]">Once all green prerequisites are resolved, start a New or Renewal Business Permit application above.</p>
        </x-ui.panel>
    @endforelse
</div>
