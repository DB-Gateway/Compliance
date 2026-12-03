@php
    $uploadErrors = $errors->getBag('uploadSitePermit');
    $dndHandoffTypes = \App\Models\SitePermit::DND_HANDOFF_TYPES;
    $bpStepStatus = collect($permitSteps)->firstWhere('id', 'business-permit')['status'] ?? 'pending';
    $initialActiveStep = $initialActivePermitStep ?? 'business-permit';

    $workspaceConfig = [
        'steps' => collect($permitSteps)->map(fn ($s) => [
            'id' => $s['id'],
            'status' => $s['status'],
            'optional' => (bool) ($s['optional'] ?? false),
        ])->values()->all(),
        'initialActiveStep' => $initialActiveStep,
        'defaultPermitType' => old('permit_type', \App\Models\SitePermit::TYPE_LEASE_CONTRACT),
    ];
@endphp

<div
    class="grid w-full min-w-0 gap-4"
    @invalid.capture="showPermitValidation($event.target.form)"
    @input="updatePermitValidation($event.target.form)"
    @change="updatePermitValidation($event.target.form)"
    data-permit-steps="{{ json_encode($workspaceConfig['steps']) }}"
    x-data="sitePermitsWorkspace(@js($workspaceConfig))"
>
    <template x-ref="validationToast">
        <div class="pl-part-toast" data-permit-validation role="alert">
            <div class="pl-part-toast-main">
                <x-icons.triangle-alert width="15" height="15" aria-hidden="true" />
                <span data-validation-message></span>
            </div>
            <button type="button" class="pl-part-toast-close" aria-label="Dismiss notice"
                @click="$el.closest('[data-permit-validation]').remove()">
                <x-icons.x width="13" height="13" />
            </button>
        </div>
    </template>

    <div class="pl-permits-workspace">
        {{-- Left / Main Column: Compact Existing GW-CMS Dossier Panels --}}
        <div class="pl-permits-main">
            <x-ui.panel variant="dossier"
                id="section-business-permit"
                class="dd-section-panel"
                x-bind:class="sectionPanelClasses('business-permit')"
                @focusin="activeLifecycleStep = 'business-permit'"
                title="Business Permit"
                title-id="business-permit-heading"
            >
                <x-slot:icon>
                    <x-icons.scroll-text width="18" height="18" />
                </x-slot:icon>

                <x-slot:actions>
                    <span id="bp-checklist-status">
                        @if ($bpStepStatus === 'completed')
                            <x-ui.badge variant="resolved" size="sm" :dot="true">Issued</x-ui.badge>
                        @elseif ($bpStepStatus === 'incomplete')
                            <x-ui.badge variant="in-progress" size="sm" :dot="true">In Progress</x-ui.badge>
                        @else
                            <x-ui.badge :variant="$evaluation['ready_for_business_permit'] ? 'resolved' : 'pending'" size="sm" :dot="true">
                                {{ $evaluation['ready_for_business_permit'] ? 'Ready to record' : 'Checklist incomplete' }}
                            </x-ui.badge>
                        @endif
                    </span>
                </x-slot:actions>

                @foreach (['startBusinessPermit', 'recordBusinessPermit'] as $bag)
                    @if ($errors->getBag($bag)->any())
                        <x-ui.alert variant="error" title="Business Permit could not be saved" :messages="$errors->getBag($bag)->all()" class="mb-3" />
                    @endif
                @endforeach

                @php
                    [$dndRequirements, $adjustableRequirements] = collect($businessPrerequisites)->partition(
                        fn ($doc) => in_array($doc['key'], $dndHandoffTypes, true)
                    );
                @endphp

                <div class="pl-checklist-box">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h3 class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-strong)]">Business Permit checklist</h3>
                        <span class="text-xs font-semibold tabular-nums text-[var(--ui-ink-muted)]">{{ $evaluation['resolved_count'] }}/{{ $evaluation['total_count'] }} ready</span>
                    </div>

                    <div class="pl-checklist-grid">
                        @foreach (['Requirements from DND' => $dndRequirements, 'Adjustable requirements' => $adjustableRequirements] as $group => $documents)
                            <section aria-label="{{ $group }}" class="min-w-0">
                                <h4 class="mb-1 text-[11px] font-semibold text-[var(--ui-ink-muted)]">{{ $group }}</h4>
                                <ul class="divide-y divide-[var(--ui-divider)]">
                                    @foreach ($documents as $doc)
                                        @php
                                            $evalItem = $doc['eval'];
                                            $optional = $doc['is_not_applicable'];
                                            $canUploadBaseline = $doc['section'] === 'business-permit' && $canManageBaseline && ! $evalItem['is_auto_resolved'];
                                            $optionalBadgeLabel = $evalItem['is_auto_resolved'] ? 'Not applicable' : ($optional ? 'Optional' : null);
                                        @endphp
                                        <li id="prereq-{{ $doc['key'] }}" class="pl-checklist-row">
                                            <div class="pl-checklist-label">
                                                <span class="sr-only">{{ $evalItem['passes_gate'] ? 'Resolved:' : 'Pending:' }}</span>
                                                @if ($optional)
                                                    <span class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-ink-muted)]" aria-hidden="true">
                                                        <x-icons.circle-minus width="13" height="13" />
                                                    </span>
                                                @elseif ($evalItem['passes_gate'])
                                                    <span class="dd-repo-check" aria-hidden="true">
                                                        <x-icons.circle-check width="13" height="13" />
                                                    </span>
                                                @else
                                                    <span class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-status-current-accent)]" aria-hidden="true">
                                                        <x-icons.clock width="13" height="13" />
                                                    </span>
                                                @endif
                                                <span class="min-w-0 break-words">{{ $doc['label'] }}</span>
                                            </div>
                                            <div class="pl-checklist-actions">
                                                @if ($evalItem['can_decide'] && $evalItem['can_mark_na'])
                                                    <form @submit.prevent="saveChecklistDecision($event, $el.closest('li'))" method="POST" action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $doc['key']]) }}">
                                                        @csrf
                                                        @method('PUT')
                                                        <input type="hidden" name="return_section" value="business-permit">
                                                        <input type="hidden" name="applicability" value="{{ $optional ? 'applicable' : 'not_applicable' }}">
                                                        @unless ($optional)
                                                            <input type="hidden" name="not_applicable_reason" value="Marked optional in the Business Permit checklist.">
                                                        @endunless
                                                        <button type="submit" :disabled="savingDecision" class="ui-badge ui-badge-sm !font-normal ring-1 ring-inset ring-[var(--ui-divider)] hover:bg-[var(--ui-surface)]"
                                                            aria-label="{{ $optional ? 'Set as required' : 'Set as optional' }} — {{ $doc['label'] }}">
                                                            {{ $optional ? 'Set as required' : 'Set as optional' }}
                                                        </button>
                                                    </form>
                                                @endif
                                                @if ($doc['preview_url'] || $doc['download_url'])
                                                    <div class="inline-flex shrink-0 items-center gap-1">
                                                        @if ($doc['preview_url'])
                                                            <button
                                                                type="button"
                                                                class="dd-view-pdf-btn"
                                                                aria-label="View {{ $doc['label'] }}"
                                                                @click="$dispatch('company-document-preview', @js([
                                                                    'title' => $doc['label'].' — '.$site->operating_name,
                                                                    'file_name' => $doc['file_name'] ?: $doc['label'],
                                                                    'preview_url' => $doc['preview_url'],
                                                                    'download_url' => $doc['download_url'],
                                                                ]))"
                                                            >
                                                                <x-icons.eye width="11" height="11" class="text-[var(--ui-crimson-600)]" aria-hidden="true" />
                                                                <span>View</span>
                                                            </button>
                                                        @endif
                                                        @if ($doc['download_url'])
                                                            <a class="dd-view-pdf-btn" href="{{ $doc['download_url'] }}" aria-label="Download {{ $doc['label'] }}">
                                                                <x-icons.download width="11" height="11" class="text-[var(--ui-crimson-600)]" aria-hidden="true" />
                                                                <span>{{ \Illuminate\Support\Str::endsWith(strtolower($doc['file_name'] ?? ''), '.pdf') ? 'PDF' : 'Download' }}</span>
                                                            </a>
                                                        @endif
                                                    </div>
                                                @endif
                                                @if ($optionalBadgeLabel !== null)
                                                    <x-ui.badge variant="neutral" size="sm" class="!font-normal">{{ $optionalBadgeLabel }}</x-ui.badge>
                                                @endif
                                            </div>
                                            <p x-cloak x-show="decisionErrorRow === $el.closest('li').id" x-text="decisionError" role="alert" class="w-full text-xs text-red-700"></p>
                                            @if ($canUploadBaseline)
                                                <div class="w-full pl-5">
                                                    <x-ui.button type="button" variant="secondary" size="sm" @click="openUpload('{{ $doc['key'] }}')">
                                                        <x-slot:icon><x-icons.upload width="13" height="13" /></x-slot:icon>
                                                        {{ $doc['permit'] ? 'Replace' : 'Upload' }}
                                                    </x-ui.button>
                                                </div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </div>
                </div>

                <div id="bp-record-controls" data-ready="{{ (int) $evaluation['ready_for_business_permit'] }}">
                    @if ($evaluation['ready_for_business_permit'])
                        @if ($site->businessPermitApplications->isEmpty())
                            @include('permits-licenses.sites.partials.business-permit-package')
                        @else
                            <div class="mt-3">
                                <h3 class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-strong)]">Record an issued permit for another year</h3>
                                @include('permits-licenses.sites.partials.business-permit-package')
                            </div>
                        @endif
                    @endif
                </div>
                @include('permits-licenses.sites.partials.business-permits-tab')
            </x-ui.panel>

            {{-- Sections 2 to 8: BFP, Sanitary, Building Inspection, DTI, Insurance, BIR, DENR --}}
            @foreach ($permitSections as $section)
                @php
                    $multipleItems = count($section['items']) > 1;
                    $singleItem = ! $multipleItems ? $section['items'][0] : null;
                    /** @var \App\Models\SitePermit|null $singlePermit */
                    $singlePermit = $singleItem['permit'] ?? null;
                @endphp
                <x-ui.panel variant="dossier"
                    id="section-{{ $section['id'] }}"
                    class="dd-section-panel"
                    x-bind:class="sectionPanelClasses('{{ $section['id'] }}')"
                    @focusin="activeLifecycleStep = '{{ $section['id'] }}'"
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

                        @if ($singleItem && ! ($singleItem['has_expiry'] ?? true))
                            <x-ui.badge variant="neutral" size="sm">No Expiry</x-ui.badge>
                        @endif

                        @if ($singlePermit && $singlePermit->requiresAddressCheck() && filled($singlePermit->printed_address))
                            @if ($singlePermit->isAddressCleared())
                                <x-ui.badge variant="resolved" size="sm">Address Matched</x-ui.badge>
                            @else
                                <x-ui.badge variant="danger" size="sm">Address Review</x-ui.badge>
                            @endif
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
                                $isAutoNa = (bool) ($evalItem['is_auto_resolved'] ?? false);
                                $isNotApplicable = ($item['status'] ?? '') === 'not_applicable';
                                $isMatchingError = $uploadErrors->any() && old('permit_type') === $reqKey;
                                $hasStoredFile = (bool) ($item['has_stored_file'] ?? false);

                                $numberId = 'permit-number-'.$reqKey;
                                $validityId = 'permit-validity-'.$reqKey;
                                $fileId = 'permit-document-'.$reqKey;

                                $itemBadge = match ($item['status']) {
                                    'valid' => ['variant' => 'resolved', 'label' => 'Valid'],
                                    'not_applicable' => ['variant' => 'neutral', 'label' => 'Not Applicable'],
                                    'expired' => ['variant' => 'danger', 'label' => 'Expired'],
                                    'address_pending' => ['variant' => 'danger', 'label' => 'Pending Address Review'],
                                    'locked' => ['variant' => 'neutral', 'label' => 'Locked until DTI is complete'],
                                    'rating_needed' => ['variant' => 'danger', 'label' => 'Rating Needed'],
                                    'missing' => ['variant' => 'danger', 'label' => 'Missing'],
                                    'incomplete' => ['variant' => 'in-progress', 'label' => 'Incomplete'],
                                    default => ['variant' => 'pending', 'label' => 'Undecided'],
                                };

                                $useThreeCol = ! empty($item['has_star_rating']) || ! empty($item['is_pco']);
                            @endphp

                            <section
                                class="pl-permit-subpart"
                                id="permit-item-{{ $reqKey }}"
                                @if ($multipleItems) aria-label="{{ $item['title'] }}" @else aria-labelledby="{{ $section['id'] }}-heading" @endif
                            >
                                @if ($multipleItems)
                                    <div class="pl-permit-subpart-head">
                                        <h3 class="pl-permit-subpart-title">{{ $item['title'] }}</h3>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <x-ui.badge
                                                :variant="$itemBadge['variant']"
                                                size="sm"
                                                :dot="! $isNotApplicable && $item['status'] !== 'locked'"
                                                class="{{ $section['id'] === 'denr' && $item['status'] === 'missing' ? '!hidden' : '' }}"
                                                data-permit-item-status="{{ $reqKey }}"
                                            >
                                                @if ($isNotApplicable)
                                                    <x-icons.circle-minus width="13" height="13" class="inline-block align-middle text-[var(--ui-ink-muted)]" aria-hidden="true" />
                                                @endif
                                                {{ $itemBadge['label'] }}
                                            </x-ui.badge>
                                            @if (($evalItem['expiring_soon'] ?? false) || ($dtiSub['expiring_soon'] ?? false))
                                                <x-ui.badge variant="in-progress" size="sm">Expiring Soon</x-ui.badge>
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                @if ((! $isNotApplicable || blank($evalItem['not_applicable_reason'] ?? null)) && ! empty($item['dti_sub_key']) && ! $evaluation['dti_renewal']['required'])
                                    <x-ui.alert variant="info">
                                        Not required because this facility is neither 3S nor equipped with a workshop.
                                    </x-ui.alert>
                                @endif

                                {{-- Address discrepancy action strip (only shown when material mismatch requires confirmation) --}}
                                @if ($permit && $permit->requiresAddressCheck() && $permit->address_check_status === \App\Models\SitePermit::ADDRESS_MATERIAL_MISMATCH)
                                    <div class="pl-address-alert">
                                        <div class="min-w-0 flex-1">
                                            <strong class="text-[var(--ui-crimson-700)]">Address mismatch:</strong>
                                            <span>{{ $permit->printed_address }}</span>
                                        </div>
                                        <x-ui.button
                                            type="button"
                                            variant="primary"
                                            size="sm"
                                            @click="openConfirmAddress(@js(route('permits-licenses.sites.permits.confirm-address', [$site, $permit])), @js($item['title']), @js($permit->printed_address))"
                                        >
                                            Confirm Same Site
                                        </x-ui.button>
                                    </div>
                                @endif

                                {{-- Compact Inline Form + Exact Two-State Replaceable Upload Strip --}}
                                @if (! $isAutoNa && ($dtiSub === null || $dtiSub['required']))
                                    <form
                                        method="POST"
                                        action="{{ route('permits-licenses.sites.permits.store', $site) }}"
                                        enctype="multipart/form-data"
                                        class="pl-permit-form"
                                        :class="{ 'is-readonly': !editing }"
                                        @submit.prevent="submitPermitForm($event, '{{ $section['id'] }}', '{{ $reqKey }}')"
                                        x-data="{
                                            editing: @js($permit === null || $isMatchingError),
                                            hasSavedPermit: @js($permit !== null),
                                            savedFile: @js($permit?->original_file_name ?? ''),
                                            hasStoredFile: @js($hasStoredFile),
                                            pickedFile: @js($permit?->original_file_name ?? ''),
                                            keepExisting: @js($hasStoredFile),
                                            previewUrl: @js($item['preview_url'] ?? ''),
                                            downloadUrl: @js($item['download_url'] ?? ''),
                                        }"
                                    >
                                        @csrf
                                        <input type="hidden" name="permit_type" value="{{ $reqKey }}">
                                        <input type="hidden" name="keep_existing_file" :value="keepExisting ? '1' : '0'">

                                        @if ($isMatchingError)
                                            <x-ui.alert variant="error" title="Please fix the following" :messages="$uploadErrors->all()" />
                                        @endif

                                        <div class="{{ $useThreeCol ? 'pl-permit-grid-3' : 'pl-permit-grid-2' }}">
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
                                                        x-bind:disabled="!editing"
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
                                                        x-bind:disabled="!editing"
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
                                                        x-bind:disabled="!editing"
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
                                                        x-bind:disabled="!editing"
                                                    />
                                                </div>
                                            @endif

                                            @if (! empty($item['has_star_rating']))
                                                <div class="ui-field">
                                                    <label for="{{ $numberId }}_star" class="ui-field-label">DTI Star Rating (1–5)</label>
                                                    <x-ui.select id="{{ $numberId }}_star" name="dti_star_rating" x-bind:disabled="!editing">
                                                        <option value="">Not yet rated</option>
                                                        @foreach ([1, 2, 3, 4, 5] as $stars)
                                                            <option
                                                                value="{{ $stars }}"
                                                                @selected((string) ($isMatchingError ? old('dti_star_rating') : ($permit?->dti_star_rating ?? '')) === (string) $stars)
                                                            >
                                                                {{ $stars }} {{ \Illuminate\Support\Str::plural('Star', $stars) }}{{ $stars === 5 ? ' (Bond Req.)' : '' }}
                                                            </option>
                                                        @endforeach
                                                    </x-ui.select>
                                                </div>
                                            @endif

                                            @if (! empty($item['is_pco']))
                                                <div class="ui-field">
                                                    <label for="{{ $numberId }}_pco_name" class="ui-field-label">
                                                        <span>Accredited PCO Full Name</span>
                                                        <span class="ui-field-required" aria-hidden="true">*</span>
                                                    </label>
                                                    <x-ui.input
                                                        id="{{ $numberId }}_pco_name"
                                                        name="pco_name"
                                                        maxlength="180"
                                                        placeholder="Accredited PCO name"
                                                        :value="$isMatchingError ? old('pco_name') : ($permit?->pco_name ?? '')"
                                                        x-bind:disabled="!editing"
                                                        required
                                                    />
                                                </div>
                                            @endif
                                        </div>

                                        @if (! empty($item['is_pco']))
                                            <label class="pl-pco-confirm">
                                                <input
                                                    type="checkbox"
                                                    name="pco_covered_site_confirmed"
                                                    value="1"
                                                    @checked($isMatchingError ? old('pco_covered_site_confirmed') : ($permit?->pco_covered_site_confirmed ?? false))
                                                    class="rounded border-slate-400"
                                                    x-bind:disabled="!editing"
                                                    required
                                                >
                                                <span>I confirm this DENR PCO Certificate of Accreditation explicitly covers <strong>{{ $site->operating_name }}</strong>.</span>
                                            </label>
                                        @endif

                                        <x-ui.file-dropzone
                                            replaceable
                                            class="permit-document-upload"
                                            :id="$fileId"
                                            name="permit_file"
                                            :required="! $hasStoredFile"
                                            :title="'Upload '.$item['document']"
                                            model="pickedFile"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            formats="PDF, PNG or JPEG up to 10 MB"
                                            :on-preview="'previewPermitFile('.\Illuminate\Support\Js::from($fileId).', previewUrl, downloadUrl, '.\Illuminate\Support\Js::from($item['title'].' — '.$site->operating_name).', pickedFile)'"
                                            :on-change="'if ($event.target.files.length) { pickedFile = $event.target.files[0].name; keepExisting = false; $event.target.required = false; }'"
                                            :on-remove="'clearLocalPreview('.\Illuminate\Support\Js::from($fileId).'); pickedFile = \'\'; keepExisting = false; const el = document.getElementById('.\Illuminate\Support\Js::from($fileId).'); if (el) { el.value = \'\'; el.required = true; }'"
                                        />

                                        <div class="pl-permit-actions-row">
                                            <div class="pl-permit-actions-end">
                                                <x-ui.button
                                                    type="button"
                                                    variant="secondary"
                                                    size="sm"
                                                    x-show="!editing"
                                                    x-cloak
                                                    @click="editing = true"
                                                >
                                                    <x-icons.pencil width="13" height="13" />
                                                    <span>Edit</span>
                                                </x-ui.button>

                                                <x-ui.button
                                                    type="button"
                                                    variant="secondary"
                                                    size="sm"
                                                    x-show="editing && hasSavedPermit"
                                                    x-cloak
                                                    @click="
                                                        $el.closest('form').reset();
                                                        clearLocalPreview({{ \Illuminate\Support\Js::from($fileId) }});
                                                        pickedFile = savedFile;
                                                        keepExisting = hasStoredFile;
                                                        editing = false;
                                                    "
                                                >
                                                    Cancel
                                                </x-ui.button>

                                                <x-ui.button
                                                    type="submit"
                                                    variant="primary"
                                                    size="sm"
                                                    x-show="editing"
                                                    x-cloak
                                                >
                                                    {{ $permit ? 'Save Changes' : 'Save & Upload' }}
                                                </x-ui.button>
                                            </div>
                                        </div>
                                    </form>
                                @endif
                            </section>
                        @endforeach
                    </div>
                </x-ui.panel>
            @endforeach
        </div>

        {{-- Right Sticky Processing Lifecycle Rail (Synced with Live Backend & Documents) --}}
        @include('permits-licenses.sites.partials.permits-lifecycle-rail')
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

    {{-- DND-Consistent Floating Toast Stack (No-Reload Feedback) --}}
    <div
        class="dd-toast-stack"
        role="status"
        aria-live="polite"
        aria-atomic="true"
        x-show="toast.visible"
        x-transition.opacity.duration.180ms
        x-cloak
    >
        <div
            class="dd-toast-card"
            :class="{
                'is-info': toast.tone === 'info',
                'is-warning': toast.tone === 'warning'
            }"
        >
            <div style="flex: 1 1 auto; min-width: 0;">
                <strong x-text="toast.title"></strong>
                <span x-text="toast.message"></span>
            </div>
            <button
                type="button"
                class="ui-combobox-icon-btn"
                aria-label="Dismiss notification"
                @click="dismissToast()"
            >
                <x-icons.x width="14" height="14" />
            </button>
        </div>
    </div>
</div>

@include('permits-licenses.corporate-documents.preview')
