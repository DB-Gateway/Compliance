@php
    $uploadErrors = $errors->getBag('uploadSitePermit');
    $startBpErrors = $errors->getBag('startBusinessPermit');
    $addressCheckedTypes = \App\Models\SitePermit::ADDRESS_CHECKED_TYPES;
    $dndHandoffTypes = \App\Models\SitePermit::DND_HANDOFF_TYPES;
    $prereqStepStatus = collect($permitSteps)->firstWhere('id', 'prerequisites')['status'] ?? 'pending';
    $bpStepStatus = collect($permitSteps)->firstWhere('id', 'business-permit')['status'] ?? 'pending';

    $workspaceConfig = [
        'steps' => $permitSteps,
        'initialActiveId' => $initialOpenPermitSection ?: 'prerequisites',
        'initialOpenSection' => $initialOpenPermitSection,
        'lackingItemsBySection' => $lackingPermitItemsBySection ?? [],
        'autoScrollLacking' => (bool) ($autoScrollLackingPermit ?? false),
        'defaultPermitType' => old('permit_type', \App\Models\SitePermit::TYPE_LEASE_CONTRACT),
    ];
@endphp

<div
    class="grid w-full min-w-0 gap-4"
    x-data="sitePermitsWorkspace(@js($workspaceConfig))"
>
    <x-ui.sticky-stepper
        class="permit-stepper"
        heading="Business Permit Requirements"
        :show-percentage="true"
        :steps="$permitSteps"
        :initial-completion="$permitsCompletionPercent"
        :initial-completed-count="$permitsCompletedCount"
        :initial-active-id="$initialOpenPermitSection ?: 'prerequisites'"
        aria-label="Business Permit compliance sections"
    />

    <div class="dd-sections">
        {{-- Section 1: Prerequisites (DND Source Documents) --}}
        <x-ui.panel
            id="section-prerequisites"
            data-dd-section="prerequisites"
            @focusin="activeStepId = 'prerequisites'"
            @click="activeStepId = 'prerequisites'"
            disclosure="prerequisites"
            :initially-open="$initialOpenPermitSection === 'prerequisites'"
            class="dd-section-anchor dd-section-panel"
            x-bind:class="sectionPanelClasses('prerequisites')"
            title="Prerequisites"
            title-id="prerequisites-heading"
        >
            <x-slot:icon>
                <x-icons.file-text width="18" height="18" />
            </x-slot:icon>

            <x-slot:actions>
                @if ($prereqStepStatus === 'completed')
                    <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
                @elseif ($prereqStepStatus === 'incomplete')
                    <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
                @else
                    <x-ui.badge variant="pending" size="sm" :dot="true">Pending</x-ui.badge>
                @endif
            </x-slot:actions>

            <div class="dd-repo-list" role="list" aria-label="DND prerequisite documents">
                @foreach ($dndPrerequisites as $doc)
                    @php
                        $evalItem = $doc['eval'];
                    @endphp
                    <div class="grid gap-2 border-b border-[var(--ui-divider)] py-3 first:pt-0 last:border-b-0 last:pb-0" id="prereq-{{ $doc['key'] }}" role="listitem">
                        <div class="dd-repo-row !border-0 !p-0">
                            <div class="dd-repo-row-main">
                                <span
                                    class="dd-repo-check {{ ! $evalItem['passes_gate'] ? 'bg-[var(--ui-surface-subtle)] text-[var(--ui-ink-subtle)]' : '' }}"
                                    aria-hidden="true"
                                >
                                    @if ($evalItem['passes_gate'])
                                        <x-icons.circle-check width="15" height="15" />
                                    @else
                                        <x-icons.clock width="15" height="15" />
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <span class="dd-repo-title">{{ $doc['label'] }}</span>
                                    <span class="dd-repo-sub">
                                        @if ($doc['is_not_applicable'])
                                            Not Applicable — {{ $evalItem['not_applicable_reason'] ?: 'Waived' }}
                                        @elseif ($doc['available'])
                                            Maintained by DND · {{ $doc['file_name'] ?: 'On file' }}{{ $doc['uploaded_at'] ? ' · Uploaded '.$doc['uploaded_at'] : '' }}
                                            @if (! $evalItem['passes_gate'])
                                                · {{ $evalItem['blocking_reason'] }}
                                            @endif
                                        @else
                                            Maintained by DND · Waiting for upload
                                        @endif
                                    </span>
                                </div>
                            </div>

                            <div class="dd-repo-row-actions flex-wrap">
                                @if ($doc['preview_url'])
                                    <button
                                        type="button"
                                        class="dd-view-pdf-btn"
                                        @click="$dispatch('company-document-preview', @js([
                                            'title' => $doc['label'].' — '.$site->operating_name,
                                            'file_name' => $doc['file_name'] ?: $doc['label'],
                                            'preview_url' => $doc['preview_url'],
                                            'download_url' => $doc['download_url'],
                                        ]))"
                                    >
                                        <x-icons.eye width="13" height="13" />
                                        <span>View PDF</span>
                                    </button>
                                @endif
                                @if ($doc['download_url'])
                                    <a class="dd-inline-action-link" href="{{ $doc['download_url'] }}">Download</a>
                                @endif
                                @if ($canManageBaseline && ! ($evalItem['is_auto_resolved'] ?? false))
                                    <x-ui.button type="button" variant="secondary" size="sm" @click="openUpload('{{ $doc['key'] }}')">
                                        <x-slot:icon><x-icons.upload width="13" height="13" /></x-slot:icon>
                                        {{ $doc['permit'] ? 'Replace' : 'Upload' }}
                                    </x-ui.button>
                                @endif
                            </div>
                        </div>

                        @if ($evalItem && $evalItem['can_decide'])
                            <form
                                method="POST"
                                action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $doc['key']]) }}"
                                class="flex flex-wrap items-end gap-2 rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-white p-2.5"
                                x-data="{ choice: @js($evalItem['applicability'] === 'undecided' ? '' : $evalItem['applicability']) }"
                            >
                                @csrf
                                @method('PUT')
                                <div class="w-48">
                                    <label for="app-{{ $doc['key'] }}" class="block text-[11px] font-bold text-[var(--ui-ink-muted)]">BP Applicability</label>
                                    <select id="app-{{ $doc['key'] }}" name="applicability" x-model="choice" required class="ui-select mt-0.5 !min-h-[34px] !py-1 text-xs">
                                        <option value="" disabled>Select applicability</option>
                                        <option value="applicable">Applicable</option>
                                        @if ($evalItem['can_mark_na'])
                                            <option value="not_applicable">Not Applicable (Exception)</option>
                                        @endif
                                    </select>
                                </div>
                                <div class="min-w-[220px] flex-1" x-show="choice === 'not_applicable'" x-cloak>
                                    <label for="reason-{{ $doc['key'] }}" class="block text-[11px] font-bold text-[var(--ui-ink-muted)]">Not Applicable Reason (Required)</label>
                                    <input
                                        id="reason-{{ $doc['key'] }}"
                                        type="text"
                                        name="not_applicable_reason"
                                        value="{{ $evalItem['not_applicable_reason'] }}"
                                        :required="choice === 'not_applicable'"
                                        placeholder="Record local LGU exception or operational reason"
                                        class="ui-input mt-0.5 !min-h-[34px] !py-1 text-xs"
                                    >
                                </div>
                                <x-ui.button type="submit" variant="secondary" size="sm">Save Decision</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-ui.panel>

        {{-- Sections 2 to 8: BFP, Sanitary, Building Inspection, DTI, Insurance, BIR, DENR --}}
        @foreach ($permitSections as $section)
            @php
                $multipleItems = count($section['items']) > 1;
            @endphp
            <x-ui.panel
                id="section-{{ $section['id'] }}"
                data-dd-section="{{ $section['id'] }}"
                @focusin="activeStepId = '{{ $section['id'] }}'"
                @click="activeStepId = '{{ $section['id'] }}'"
                :disclosure="$section['id']"
                :initially-open="$initialOpenPermitSection === $section['id']"
                class="dd-section-anchor dd-section-panel"
                x-bind:class="sectionPanelClasses('{{ $section['id'] }}')"
                :title="$section['title']"
                title-id="{{ $section['id'] }}-heading"
            >
                <x-slot:icon>
                    <x-dynamic-component :component="'icons.'.$section['icon']" width="18" height="18" />
                </x-slot:icon>

                <x-slot:actions>
                    @if ($section['status'] === 'completed')
                        <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
                    @elseif ($section['status'] === 'incomplete')
                        <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
                    @else
                        <x-ui.badge variant="pending" size="sm" :dot="true">Pending</x-ui.badge>
                    @endif
                </x-slot:actions>

                <div class="dd-parts-stack">
                    @foreach ($section['items'] as $item)
                        @php
                            $reqKey = $item['key'];
                            /** @var \App\Models\SitePermit|null $permit */
                            $permit = $item['permit'];
                            $evalItem = $item['eval'];
                            $dtiSub = $item['dti_sub'] ?? null;
                            $versions = $permitHistory->get($reqKey, collect());
                            $isAutoNa = (bool) ($evalItem['is_auto_resolved'] ?? false);
                            $isNotApplicable = ($item['status'] ?? '') === 'not_applicable';
                            $isMatchingError = $uploadErrors->any() && old('permit_type') === $reqKey;

                            $numberId = 'permit-number-'.$reqKey;
                            $issuedId = 'permit-issued-'.$reqKey;
                            $validityId = 'permit-validity-'.$reqKey;
                            $addressId = 'permit-address-'.$reqKey;
                            $fileId = 'permit-document-'.$reqKey;

                            $itemBadge = match ($item['status']) {
                                'valid' => ['variant' => 'resolved', 'label' => 'Valid'],
                                'not_applicable' => ['variant' => 'neutral', 'label' => 'Not Applicable'],
                                'expired' => ['variant' => 'danger', 'label' => 'Expired'],
                                'address_pending' => ['variant' => 'danger', 'label' => 'Pending Address Review'],
                                'rating_needed' => ['variant' => 'danger', 'label' => 'Rating Needed'],
                                'missing' => ['variant' => 'in-progress', 'label' => 'Missing'],
                                'incomplete' => ['variant' => 'in-progress', 'label' => 'Incomplete'],
                                default => ['variant' => 'pending', 'label' => 'Undecided'],
                            };
                        @endphp

                        <section
                            class="dd-part"
                            id="prereq-{{ $reqKey }}"
                            @if ($multipleItems) aria-label="{{ $item['title'] }}" @else aria-labelledby="{{ $section['id'] }}-heading" @endif
                        >
                            @if ($multipleItems)
                                <div class="dd-part-head">
                                    <h3 class="dd-part-title">{{ $item['title'] }}</h3>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.badge :variant="$itemBadge['variant']" size="sm" :dot="true">{{ $itemBadge['label'] }}</x-ui.badge>
                                        @if (($evalItem['expiring_soon'] ?? false) || ($dtiSub['expiring_soon'] ?? false))
                                            <x-ui.badge variant="in-progress" size="sm">Expiring Soon</x-ui.badge>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :variant="$itemBadge['variant']" size="sm" :dot="true">{{ $itemBadge['label'] }}</x-ui.badge>
                                    @if (($evalItem['expiring_soon'] ?? false))
                                        <x-ui.badge variant="in-progress" size="sm">Expiring Soon</x-ui.badge>
                                    @endif
                                    @if (! empty($item['has_star_rating']) && $evaluation['dti_renewal']['rating_needed'])
                                        <x-ui.badge variant="danger" size="sm">Rating Needed</x-ui.badge>
                                    @elseif (! empty($item['has_star_rating']) && $evaluation['dti_renewal']['star_rating'])
                                        <x-ui.badge variant="info" size="sm">{{ $evaluation['dti_renewal']['star_rating'] }}-Star Rating</x-ui.badge>
                                    @endif
                                </div>
                            @endif

                            @if ($evalItem && $evalItem['blocking_reason'] !== '')
                                <p class="m-0 text-xs font-medium text-[var(--ui-crimson-600)]">{{ $evalItem['blocking_reason'] }}</p>
                            @endif

                            @if ((! $isNotApplicable || blank($evalItem['not_applicable_reason'] ?? null)) && ! empty($item['dti_sub_key']) && ! $evaluation['dti_renewal']['required'])
                                <x-ui.alert variant="info">
                                    Not required because this facility is neither 3S nor equipped with a workshop.
                                </x-ui.alert>
                            @endif

                            {{-- Current Uploaded Record Metadata & Address Verification --}}
                            @if ($permit)
                                <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs grid gap-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap gap-x-5 gap-y-1 text-[var(--ui-ink)]">
                                            @if (! empty($item['is_bir']))
                                                <span><strong>BIR OCN:</strong> {{ $permit->bir_ocn ?: '—' }}</span>
                                                <span><strong>Branch TIN:</strong> {{ $permit->bir_tin ?: '—' }}</span>
                                            @else
                                                <span><strong>Number:</strong> {{ $permit->permit_number ?: '—' }}</span>
                                            @endif
                                            <span><strong>Issued:</strong> {{ $permit->issued_date?->format('M d, Y') ?? '—' }}</span>
                                            <span><strong>Expiry:</strong> {{ $permit->expiry_date?->format('M d, Y') ?? 'No expiry' }}</span>
                                            @if (! empty($item['has_star_rating']))
                                                <span><strong>Star Rating:</strong> {{ $permit->dti_star_rating ? $permit->dti_star_rating.'-Star' : 'Rating needed' }}</span>
                                            @endif
                                            @if (! empty($item['is_pco']))
                                                <span><strong>PCO:</strong> {{ $permit->pco_name ?: 'Not set' }} ({{ $permit->pco_covered_site_confirmed ? 'Site Confirmed' : 'Site Unconfirmed' }})</span>
                                            @endif
                                            <span><strong>File (v{{ $permit->version_number }}):</strong> {{ $permit->original_file_name }}</span>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                class="dd-view-pdf-btn"
                                                @click="$dispatch('company-document-preview', @js([
                                                    'title' => $item['title'].' — '.$site->operating_name,
                                                    'file_name' => $permit->original_file_name,
                                                    'preview_url' => route('permits-licenses.sites.permits.download', [$site, $permit, 'preview' => 1]),
                                                    'download_url' => route('permits-licenses.sites.permits.download', [$site, $permit]),
                                                ]))"
                                            >
                                                <x-icons.eye width="13" height="13" />
                                                <span>View PDF</span>
                                            </button>
                                            <a class="dd-inline-action-link" href="{{ route('permits-licenses.sites.permits.download', [$site, $permit]) }}">
                                                Download v{{ $permit->version_number }}
                                            </a>
                                        </div>
                                    </div>

                                    @if ($permit->requiresAddressCheck())
                                        <div class="border-t border-[var(--ui-divider)] pt-2 flex flex-wrap items-start justify-between gap-2">
                                            <div class="min-w-0 flex-1">
                                                @php
                                                    $addrBadge = match ($permit->address_check_status) {
                                                        \App\Models\SitePermit::ADDRESS_MATCHED => ['variant' => 'resolved', 'label' => 'Address Matched'],
                                                        \App\Models\SitePermit::ADDRESS_SPACING_NOTICE => ['variant' => 'info', 'label' => 'Spacing Notice (Nonblocking)'],
                                                        \App\Models\SitePermit::ADDRESS_POSTAL_CODE_WARNING => ['variant' => 'in-progress', 'label' => 'Postal Code Warning (Nonblocking)'],
                                                        \App\Models\SitePermit::ADDRESS_CONFIRMED_SAME_SITE => ['variant' => 'resolved', 'label' => 'Same Site Confirmed'],
                                                        default => ['variant' => 'danger', 'label' => 'Material Address Discrepancy — Pending'],
                                                    };
                                                @endphp
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <x-ui.badge :variant="$addrBadge['variant']" size="sm">{{ $addrBadge['label'] }}</x-ui.badge>
                                                    <span class="text-[var(--ui-ink-muted)]">{{ $permit->address_check_message }}</span>
                                                </div>
                                                <p class="mt-1 mb-0 text-[var(--ui-ink-muted)]">
                                                    <strong>Printed on permit:</strong> {{ $permit->printed_address }}
                                                </p>
                                                @if ($permit->address_check_status === \App\Models\SitePermit::ADDRESS_CONFIRMED_SAME_SITE)
                                                    <p class="mt-1 mb-0 text-[var(--ui-ink)]">
                                                        <strong>Same-site review:</strong> {{ $permit->address_review_reason }}
                                                        ({{ $permit->addressReviewer?->name ?? 'Reviewer' }} · {{ $permit->address_reviewed_at?->timezone('Asia/Manila')->format('M d, Y g:i A') }})
                                                    </p>
                                                @endif
                                            </div>

                                            @if ($permit->address_check_status === \App\Models\SitePermit::ADDRESS_MATERIAL_MISMATCH)
                                                <x-ui.button
                                                    type="button"
                                                    variant="primary"
                                                    size="sm"
                                                    @click="openConfirmAddress(@js(route('permits-licenses.sites.permits.confirm-address', [$site, $permit])), @js($item['title']), @js($permit->printed_address))"
                                                >
                                                    Confirm Same Site
                                                </x-ui.button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endif

                            {{-- Inline Upload & Details Form (Before-Layout Grid + Dropzone) --}}
                            @if (! $isAutoNa && ! (! empty($item['dti_sub_key']) && ! $evaluation['dti_renewal']['required']))
                                <form
                                    method="POST"
                                    action="{{ route('permits-licenses.sites.permits.store', $site) }}"
                                    enctype="multipart/form-data"
                                    class="dd-part-box grid gap-4 bg-white"
                                    x-data="{ pickedFile: '', lackingToastOpen: @js(! empty($item['is_lacking'])) }"
                                >
                                    @csrf
                                    <input type="hidden" name="permit_type" value="{{ $reqKey }}">

                                    @if ($isMatchingError)
                                        <x-ui.alert variant="error" title="Please fix the following" :messages="$uploadErrors->all()" />
                                    @endif

                                    @if (! empty($item['is_lacking']))
                                        <div
                                            class="pl-part-toast"
                                            role="status"
                                            aria-live="polite"
                                            x-show="lackingToastOpen && isUploadPulsing('{{ $reqKey }}') && !pickedFile"
                                            x-transition.opacity.duration.200ms
                                        >
                                            <div class="pl-part-toast-main">
                                                <span class="pl-part-toast-icon" aria-hidden="true">
                                                    <x-icons.triangle-alert width="15" height="15" />
                                                </span>
                                                <span class="pl-part-toast-text">
                                                    <strong>{{ $item['status'] === 'expired' ? 'Expired document:' : 'Lacking document:' }}</strong>
                                                    Upload {{ $item['document'] }} below to complete this requirement.
                                                </span>
                                            </div>
                                            <button
                                                type="button"
                                                class="pl-part-toast-close"
                                                aria-label="Dismiss notice"
                                                @click="lackingToastOpen = false"
                                            >
                                                <x-icons.x width="13" height="13" />
                                            </button>
                                        </div>
                                    @endif

                                    <div class="dd-form-grid">
                                        @if (! empty($item['is_bir']))
                                            <div class="ui-field">
                                                <label for="{{ $numberId }}_ocn" class="ui-field-label">
                                                    <span>BIR Official Certificate Number (OCN)</span>
                                                    <span class="ui-field-required" aria-hidden="true">*</span>
                                                </label>
                                                <x-ui.input
                                                    id="{{ $numberId }}_ocn"
                                                    name="bir_ocn"
                                                    maxlength="120"
                                                    :value="$isMatchingError ? old('bir_ocn') : ($permit?->bir_ocn ?? '')"
                                                    placeholder="e.g. 3RC0001999111"
                                                    required
                                                />
                                            </div>

                                            <div class="ui-field">
                                                <label for="{{ $numberId }}_tin" class="ui-field-label">
                                                    <span>Branch TIN No.</span>
                                                    <span class="ui-field-required" aria-hidden="true">*</span>
                                                </label>
                                                <x-ui.input
                                                    id="{{ $numberId }}_tin"
                                                    name="bir_tin"
                                                    maxlength="50"
                                                    :value="$isMatchingError ? old('bir_tin') : ($permit?->bir_tin ?? '')"
                                                    placeholder="e.g. 008-451-220-00001"
                                                    required
                                                />
                                            </div>
                                        @else
                                            <div class="ui-field">
                                                <label for="{{ $numberId }}" class="ui-field-label">
                                                    <span>{{ $item['number_label'] }}</span>
                                                    <span class="ui-field-required" aria-hidden="true">*</span>
                                                </label>
                                                <x-ui.input
                                                    :id="$numberId"
                                                    name="permit_number"
                                                    maxlength="120"
                                                    :value="$isMatchingError ? old('permit_number') : ($permit?->permit_number ?? '')"
                                                    required
                                                />
                                            </div>
                                        @endif

                                        @if ($item['has_expiry'])
                                            <div class="ui-field">
                                                <label for="{{ $validityId }}" class="ui-field-label">
                                                    <span>Validity / Expiry Date</span>
                                                    @if ($item['expiry_required'])
                                                        <span class="ui-field-required" aria-hidden="true">*</span>
                                                    @endif
                                                </label>
                                                <x-ui.input
                                                    :id="$validityId"
                                                    type="date"
                                                    name="expiry_date"
                                                    :value="$isMatchingError ? old('expiry_date') : ($permit?->expiry_date?->toDateString() ?? '')"
                                                    :required="$item['expiry_required']"
                                                />
                                            </div>
                                        @else
                                            <div class="ui-field">
                                                <span class="ui-field-label">Validity</span>
                                                <div class="ui-readonly">No expiry</div>
                                            </div>
                                        @endif

                                        <div class="ui-field">
                                            <label for="{{ $issuedId }}" class="ui-field-label">Issued Date</label>
                                            <x-ui.input
                                                :id="$issuedId"
                                                type="date"
                                                name="issued_date"
                                                :value="$isMatchingError ? old('issued_date') : ($permit?->issued_date?->toDateString() ?? '')"
                                            />
                                        </div>

                                        @if (! empty($item['has_star_rating']))
                                            <div class="ui-field">
                                                <label for="{{ $numberId }}_star" class="ui-field-label">DTI Star Rating (1–5)</label>
                                                <x-ui.select id="{{ $numberId }}_star" name="dti_star_rating">
                                                    <option value="">Not yet rated (show Rating needed)</option>
                                                    @foreach ([1, 2, 3, 4, 5] as $stars)
                                                        <option
                                                            value="{{ $stars }}"
                                                            @selected((string) ($isMatchingError ? old('dti_star_rating') : ($permit?->dti_star_rating ?? '')) === (string) $stars)
                                                        >
                                                            {{ $stars }} {{ \Illuminate\Support\Str::plural('Star', $stars) }}{{ $stars === 5 ? ' (Requires Performance Bond)' : '' }}
                                                        </option>
                                                    @endforeach
                                                </x-ui.select>
                                            </div>
                                        @endif

                                        @if (! empty($item['is_pco']))
                                            <div class="ui-field ui-field-full rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 grid gap-3">
                                                <div class="ui-field">
                                                    <label for="{{ $numberId }}_pco_name" class="ui-field-label">
                                                        <span>Accredited Pollution Control Officer (PCO) Full Name</span>
                                                        <span class="ui-field-required" aria-hidden="true">*</span>
                                                    </label>
                                                    <x-ui.input
                                                        id="{{ $numberId }}_pco_name"
                                                        name="pco_name"
                                                        maxlength="180"
                                                        :value="$isMatchingError ? old('pco_name') : ($permit?->pco_name ?? '')"
                                                        required
                                                    />
                                                </div>
                                                <label class="flex items-start gap-2 text-xs text-[var(--ui-ink)]">
                                                    <input
                                                        type="checkbox"
                                                        name="pco_covered_site_confirmed"
                                                        value="1"
                                                        @checked($isMatchingError ? old('pco_covered_site_confirmed') : ($permit?->pco_covered_site_confirmed ?? false))
                                                        class="mt-0.5 rounded border-slate-400"
                                                        required
                                                    >
                                                    <span>I confirm this DENR PCO Certificate of Accreditation explicitly covers <strong>{{ $site->operating_name }}</strong>.</span>
                                                </label>
                                            </div>
                                        @endif

                                        @if ($item['address_checked'])
                                            <div class="ui-field ui-field-full">
                                                <label for="{{ $addressId }}" class="ui-field-label">
                                                    <span>Address Printed on Permit</span>
                                                    <span class="ui-field-required" aria-hidden="true">*</span>
                                                </label>
                                                <x-ui.textarea
                                                    :id="$addressId"
                                                    name="printed_address"
                                                    rows="2"
                                                    :value="$isMatchingError ? old('printed_address') : ($permit?->printed_address ?: $site->lease_reference_address)"
                                                    required
                                                />
                                            </div>
                                        @endif

                                        <div
                                            class="ui-field-full"
                                            @if (! empty($item['is_lacking'])) data-lacking-upload="{{ $reqKey }}" @endif
                                            :class="{ 'pl-lacking-upload': isUploadPulsing('{{ $reqKey }}') && !pickedFile }"
                                        >
                                            <x-ui.file-dropzone
                                                class="permit-document-upload"
                                                :id="$fileId"
                                                name="permit_file"
                                                :title="'Upload '.$item['document']"
                                                model="pickedFile"
                                                accept=".pdf,.jpg,.jpeg,.png"
                                                formats="PDF, JPG, PNG up to 10 MB"
                                                :compact="true"
                                                :preview="false"
                                                on-change="if ($event.target.files.length) { pickedFile = $event.target.files[0].name; }"
                                                :on-remove="'pickedFile = \'\'; const el = document.getElementById('.\Illuminate\Support\Js::from($fileId).'); if (el) el.value = \'\';'"
                                            >
                                                <x-slot:icon>
                                                    <x-dynamic-component :component="'icons.'.($item['icon'] ?? $section['icon'])" width="20" height="20" />
                                                </x-slot:icon>
                                            </x-ui.file-dropzone>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <x-ui.button type="submit" variant="primary" size="sm">
                                            <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                                            {{ $permit ? 'Upload Replacement Version' : 'Save & Upload' }}
                                        </x-ui.button>
                                    </div>
                                </form>
                            @endif

                            {{-- Explicit Applicability Decision (Optional / Not Applicable with Reason) --}}
                            @if ($evalItem && $evalItem['can_decide'])
                                <form
                                    method="POST"
                                    action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $reqKey]) }}"
                                    class="flex flex-wrap items-end gap-2 rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-white p-2.5"
                                    x-data="{ choice: @js($evalItem['applicability'] === 'undecided' ? '' : $evalItem['applicability']) }"
                                >
                                    @csrf
                                    @method('PUT')
                                    <div class="w-48">
                                        <label for="app-{{ $reqKey }}" class="block text-[11px] font-bold text-[var(--ui-ink-muted)]">BP Applicability</label>
                                        <select id="app-{{ $reqKey }}" name="applicability" x-model="choice" required class="ui-select mt-0.5 !min-h-[34px] !py-1 text-xs">
                                            <option value="" disabled>Select applicability</option>
                                            <option value="applicable">Applicable</option>
                                            @if ($evalItem['can_mark_na'])
                                                <option value="not_applicable">Not Applicable (Exception)</option>
                                            @endif
                                        </select>
                                    </div>
                                    <div class="min-w-[220px] flex-1" x-show="choice === 'not_applicable'" x-cloak>
                                        <label for="reason-{{ $reqKey }}" class="block text-[11px] font-bold text-[var(--ui-ink-muted)]">Not Applicable Reason (Required)</label>
                                        <input
                                            id="reason-{{ $reqKey }}"
                                            type="text"
                                            name="not_applicable_reason"
                                            value="{{ $evalItem['not_applicable_reason'] }}"
                                            :required="choice === 'not_applicable'"
                                            placeholder="Record local LGU exception or operational reason"
                                            class="ui-input mt-0.5 !min-h-[34px] !py-1 text-xs"
                                        >
                                    </div>
                                    <x-ui.button type="submit" variant="secondary" size="sm">Save Decision</x-ui.button>
                                </form>
                            @endif

                            @if ($versions->count() > 1)
                                <details class="text-xs text-[var(--ui-ink-muted)]">
                                    <summary class="cursor-pointer font-semibold text-[var(--ui-cobalt-600)]">Previous Versions ({{ $versions->count() - 1 }})</summary>
                                    <ul class="mt-1.5 space-y-1">
                                        @foreach ($versions->where('is_current', false) as $oldVer)
                                            <li class="flex items-center justify-between gap-2 rounded bg-[var(--ui-surface-subtle)] px-2.5 py-1">
                                                <span>v{{ $oldVer->version_number }} · {{ $oldVer->permit_number ?: 'No number' }} · {{ $oldVer->original_file_name }} (Expiry: {{ $oldVer->expiry_date?->format('M d, Y') ?? 'None' }})</span>
                                                <a class="font-semibold text-[var(--ui-cobalt-600)] hover:underline" href="{{ route('permits-licenses.sites.permits.download', [$site, $oldVer]) }}">Download</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </section>
                    @endforeach
                </div>
            </x-ui.panel>
        @endforeach

        {{-- Section 9: Business Permit Application & Renewals --}}
        <x-ui.panel
            id="section-business-permit"
            data-dd-section="business-permit"
            @focusin="activeStepId = 'business-permit'"
            @click="activeStepId = 'business-permit'"
            disclosure="business-permit"
            :initially-open="$initialOpenPermitSection === 'business-permit'"
            class="dd-section-anchor dd-section-panel"
            x-bind:class="sectionPanelClasses('business-permit')"
            title="Business Permit"
            title-id="business-permit-heading"
        >
            <x-slot:icon>
                <x-icons.scroll-text width="18" height="18" />
            </x-slot:icon>

            <x-slot:actions>
                @if ($bpStepStatus === 'completed')
                    <x-ui.badge variant="resolved" size="sm" :dot="true">Issued</x-ui.badge>
                @elseif ($bpStepStatus === 'incomplete')
                    <x-ui.badge variant="in-progress" size="sm" :dot="true">In Progress</x-ui.badge>
                @else
                    <x-ui.badge variant="pending" size="sm" :dot="true">Pending</x-ui.badge>
                @endif
            </x-slot:actions>

            @include('permits-licenses.sites.partials.business-permits-tab')
        </x-ui.panel>
    </div>

    {{-- Confirm Same Site Address Override Dialog --}}
    <x-ui.dialog id="confirmAddressDialog" title="Confirm Same-Site Address Discrepancy" size="md">
        <form method="POST" :action="confirmAction" class="grid gap-4">
            @csrf
            <input type="hidden" name="reviewed_reference_address" value="{{ $site->lease_reference_address }}">
            <p class="text-xs font-semibold text-[var(--ui-ink-strong)]" x-text="confirmTitle"></p>

            <div class="grid gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs">
                <div>
                    <span class="font-bold text-[var(--ui-ink-subtle)]">Lease Reference Address:</span>
                    <p class="mt-0.5 text-[var(--ui-ink-strong)]">{{ $site->lease_reference_address ?: 'Not set' }}</p>
                </div>
                <div class="border-t border-[var(--ui-divider)] pt-2">
                    <span class="font-bold text-[var(--ui-ink-subtle)]">Printed Permit Address:</span>
                    <p class="mt-0.5 text-[var(--ui-ink-strong)]" x-text="confirmPrintedAddress"></p>
                </div>
            </div>

            <x-ui.field label="Explanation Confirming Same Site" for="confirm_address_reason" required hint="Your name, timestamp, and explanation will be retained in the audit record. If this permit belongs to another site, cancel and upload a corrected file instead.">
                <x-ui.textarea id="confirm_address_reason" name="reason" required minlength="10" maxlength="1000" placeholder="e.g. LGU uses old street name alias for the same building lot covered by the lease contract." />
            </x-ui.field>

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Confirm Same Site</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>

    {{-- Baseline DND Document Upload Dialog (Existing Operating Site or System Admin) --}}
    @if ($canManageBaseline)
        <x-ui.dialog id="uploadSitePermitDialog" title="Upload Baseline Site Document" size="md">
            <form method="POST" action="{{ route('permits-licenses.sites.permits.store', $site) }}" enctype="multipart/form-data" class="grid gap-4">
                @csrf
                <x-ui.field label="Baseline Document Type" for="baseline_permit_type" required>
                    <x-ui.select id="baseline_permit_type" name="permit_type" x-model="permitType" required>
                        @foreach ($dndHandoffTypes as $handoffKey)
                            <option value="{{ $handoffKey }}">{{ $permitTypes[$handoffKey] ?? $handoffKey }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Reference / Permit Number" for="baseline_permit_number" required>
                    <x-ui.input id="baseline_permit_number" name="permit_number" maxlength="120" required />
                </x-ui.field>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Issued Date" for="baseline_issued_date">
                        <x-ui.input id="baseline_issued_date" type="date" name="issued_date" />
                    </x-ui.field>
                    <x-ui.field label="Expiry Date (Optional)" for="baseline_expiry_date">
                        <x-ui.input id="baseline_expiry_date" type="date" name="expiry_date" />
                    </x-ui.field>
                </div>

                <x-ui.field label="Document File (PDF, JPG, PNG — max 10 MB)" for="baseline_permit_file" required>
                    <x-ui.file-input id="baseline_permit_file" name="permit_file" accept=".pdf,.jpg,.jpeg,.png" required />
                </x-ui.field>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="submit">Save Document Version</x-ui.button>
                </div>
            </form>
        </x-ui.dialog>
    @endif
</div>

@include('permits-licenses.corporate-documents.preview')
