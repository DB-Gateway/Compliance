@php
    $uploadErrors = $errors->getBag('uploadSitePermit');
    $startBpErrors = $errors->getBag('startBusinessPermit');
    $dndHandoffTypes = \App\Models\SitePermit::DND_HANDOFF_TYPES;
    $bpStepStatus = collect($permitSteps)->firstWhere('id', 'business-permit')['status'] ?? 'pending';

    $workspaceConfig = [
        'steps' => $permitSteps,
        'initialActiveId' => $initialOpenPermitSection ?: 'business-permit',
        'initialOpenSection' => $initialOpenPermitSection,
        'autoScrollLacking' => (bool) ($autoScrollLackingPermit ?? false),
        'defaultPermitType' => old('permit_type', \App\Models\SitePermit::TYPE_LEASE_CONTRACT),
    ];
@endphp

<div
    class="grid w-full min-w-0 gap-4"
    @invalid.capture="showPermitValidation($event.target.form)"
    @input="updatePermitValidation($event.target.form)"
    @change="updatePermitValidation($event.target.form)"
    data-permit-steps="{{ json_encode($permitSteps) }}"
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
    <x-ui.sticky-stepper
        class="permit-stepper"
        :show-optional-status="true"
        heading="Business Permit Requirements"
        :show-percentage="true"
        :steps="$permitSteps"
        :initial-completion="$permitsCompletionPercent"
        :initial-completed-count="$permitsCompletedCount"
        :initial-active-id="$initialOpenPermitSection ?: 'business-permit'"
        aria-label="Business Permit compliance sections"
    />

    <div class="dd-sections">
        <x-ui.panel variant="dossier"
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
                [$adjustable, $fixed] = collect($businessPrerequisites)->partition(
                    fn ($doc) => $doc['eval']['can_decide'] && $doc['eval']['can_mark_na']
                );
            @endphp
            <h3 class="text-sm font-semibold">Business Permit checklist</h3>
            <div class="mt-2 grid items-start gap-4 md:grid-cols-2">
                @foreach (['Fixed requirements' => $fixed, 'Adjustable requirements' => $adjustable] as $group => $documents)
                    <section aria-label="{{ $group }}" class="min-w-0">
                        <h4 class="mb-1 text-xs font-semibold text-[var(--ui-ink-muted)]">{{ $group }}</h4>
                        <ul class="divide-y divide-[var(--ui-divider)]">
                            @foreach ($documents as $doc)
                                @php
                                    $evalItem = $doc['eval'];
                                    $optional = $doc['is_not_applicable'];
                                    $canJump = $doc['section'] !== 'business-permit' && ! in_array($doc['key'], $dndHandoffTypes, true);
                                    $hasFileActions = $doc['preview_url'] || $doc['download_url'] || ($evalItem['can_decide'] && $evalItem['applicability'] === 'undecided');
                                    $status = $evalItem['is_auto_resolved'] ? 'Not applicable' : ($optional ? 'Optional' : 'Required');
                                    $badgeVariant = match (true) {
                                        $optional, $evalItem['is_auto_resolved'] => 'neutral',
                                        $evalItem['passes_gate'] => 'resolved',
                                        default => 'in-progress',
                                    };
                                @endphp
                                <li id="prereq-{{ $doc['key'] }}" x-data="{ expanded: false }"
                                    class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 py-1">
                                    <button type="button" class="flex min-h-7 min-w-0 items-center gap-2 rounded text-left text-[13px] font-medium leading-snug hover:underline"
                                        @if ($canJump)
                                            data-checklist-target="permit-item-{{ $doc['key'] }}"
                                            @click.stop="navigateToStep(@js($doc['section']), true, $el.dataset.checklistTarget)"
                                        @else
                                            @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="bp-actions-{{ $doc['key'] }}"
                                        @endif
                                        aria-label="{{ $doc['label'] }} — {{ $status }}, {{ $evalItem['passes_gate'] ? 'resolved' : 'pending' }}">
                                        @if ($optional)
                                            <x-icons.circle-minus width="15" height="15" class="shrink-0 text-[var(--ui-ink-muted)]" aria-hidden="true" />
                                        @elseif ($evalItem['passes_gate'])
                                            <x-icons.circle-check width="15" height="15" class="shrink-0 text-green-700" aria-hidden="true" />
                                        @else
                                            <x-icons.clock width="15" height="15" class="shrink-0 text-[var(--ui-ink-muted)]" aria-hidden="true" />
                                        @endif
                                        {{ $doc['label'] }}
                                    </button>
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if ($canJump && $hasFileActions)
                                            <button type="button" class="grid size-7 place-items-center rounded text-[var(--ui-ink-muted)] hover:bg-[var(--ui-surface-subtle)]"
                                                @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="bp-actions-{{ $doc['key'] }}"
                                                aria-label="Actions for {{ $doc['label'] }}">
                                                <x-icons.chevron-down width="14" height="14" />
                                            </button>
                                        @endif
                                        @if ($evalItem['can_decide'] && $evalItem['can_mark_na'])
                                            <form @submit.prevent="saveChecklistDecision($event, $el.closest('li'))" method="POST" action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $doc['key']]) }}">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="return_section" value="business-permit">
                                                <input type="hidden" name="applicability" value="{{ $optional ? 'applicable' : 'not_applicable' }}">
                                                @unless ($optional)
                                                    <input type="hidden" name="not_applicable_reason" value="Marked optional in the Business Permit checklist.">
                                                @endunless
                                                <button type="submit" :disabled="savingDecision" class="ui-badge ui-badge-sm !font-normal ring-1 ring-inset ring-[var(--ui-divider)] hover:bg-[var(--ui-surface-subtle)]"
                                                    aria-label="{{ $optional ? 'Set as required' : 'Set as optional' }} — {{ $doc['label'] }}">
                                                    {{ $optional ? 'Set as required' : 'Set as optional' }}
                                                </button>
                                            </form>
                                        @endif
                                        <x-ui.badge :variant="$badgeVariant" size="sm" class="!font-normal">{{ $status }}</x-ui.badge>
                                    </div>
                                    <p x-cloak x-show="decisionErrorRow === $el.closest('li').id" x-text="decisionError" role="alert" class="col-span-full text-xs text-red-700"></p>
                                    <div id="bp-actions-{{ $doc['key'] }}" x-show="expanded" x-cloak class="col-span-full flex flex-wrap items-center gap-2 pl-6">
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
                                                <span>Preview file</span>
                                            </button>
                                        @endif
                                        @if ($doc['download_url'])
                                            <a class="dd-inline-action-link" href="{{ $doc['download_url'] }}">Download</a>
                                        @endif
                                        @if ($doc['section'] === 'business-permit' && $canManageBaseline && ! $evalItem['is_auto_resolved'])
                                            <x-ui.button type="button" variant="secondary" size="sm" @click="openUpload('{{ $doc['key'] }}')">
                                                <x-slot:icon><x-icons.upload width="13" height="13" /></x-slot:icon>
                                                {{ $doc['permit'] ? 'Replace' : 'Upload' }}
                                            </x-ui.button>
                                        @endif

                                        @if ($evalItem['can_decide'] && $evalItem['applicability'] === 'undecided')
                                            <form @submit.prevent="saveChecklistDecision($event, $el.closest('li'))" method="POST" action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $doc['key']]) }}">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="return_section" value="business-permit">
                                                <input type="hidden" name="applicability" value="applicable">
                                                <x-ui.button type="submit" variant="secondary" size="sm">Confirm required</x-ui.button>
                                            </form>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
            <div id="bp-record-controls" data-ready="{{ (int) $evaluation['ready_for_business_permit'] }}">
            @if ($evaluation['ready_for_business_permit'])
                @if ($site->businessPermitApplications->isEmpty())
                    @include('permits-licenses.sites.partials.business-permit-package')
                @else
                    <details class="mt-4" @if ($errors->getBag('recordBusinessPermit')->any()) open @endif>
                        <summary class="cursor-pointer font-semibold">Record an issued permit for another year</summary>
                        @include('permits-licenses.sites.partials.business-permit-package')
                    </details>
                @endif
            @endif
            </div>
            @include('permits-licenses.sites.partials.business-permits-tab')
        </x-ui.panel>

        {{-- Sections 2 to 8: BFP, Sanitary, Building Inspection, DTI, Insurance, BIR, DENR --}}
        @foreach ($permitSections as $section)
            @php
                $multipleItems = count($section['items']) > 1;
            @endphp
            <x-ui.panel variant="dossier"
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
                            $validityId = 'permit-validity-'.$reqKey;
                            $fileId = 'permit-document-'.$reqKey;

                            $itemBadge = match ($item['status']) {
                                'valid' => ['variant' => 'resolved', 'label' => 'Valid'],
                                'not_applicable' => ['variant' => 'neutral', 'label' => 'Not Applicable'],
                                'expired' => ['variant' => 'danger', 'label' => 'Expired'],
                                'address_pending' => ['variant' => 'danger', 'label' => 'Pending Address Review'],
                                'locked' => ['variant' => 'neutral', 'label' => 'Locked until DTI is complete'],
                                'rating_needed' => ['variant' => 'danger', 'label' => 'Rating Needed'],
                                'missing' => ['variant' => 'in-progress', 'label' => 'Missing'],
                                'incomplete' => ['variant' => 'in-progress', 'label' => 'Incomplete'],
                                default => ['variant' => 'pending', 'label' => 'Undecided'],
                            };
                        @endphp

                        <section
                            class="dd-part"
                            id="permit-item-{{ $reqKey }}"
                            tabindex="-1"
                            @if ($multipleItems) aria-label="{{ $item['title'] }}" @else aria-labelledby="{{ $section['id'] }}-heading" @endif
                        >
                            @if ($multipleItems)
                                <div class="dd-part-head">
                                    <h3 class="dd-part-title">{{ $item['title'] }}</h3>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.badge
                                            :variant="$itemBadge['variant']"
                                            size="sm"
                                            :dot="! $isNotApplicable"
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
                                            @if ($permit->issued_date)
                                                <span><strong>Issued:</strong> {{ $permit->issued_date->format('M d, Y') }}</span>
                                            @endif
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

                                    @if ($permit->requiresAddressCheck() && filled($permit->printed_address))
                                        <div class="border-t border-[var(--ui-divider)] pt-2 flex flex-wrap items-start justify-between gap-2">
                                            <div class="min-w-0 flex-1">
                                                <p class="m-0 text-[var(--ui-ink-muted)]">{{ $permit->address_check_message }}</p>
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
                            @if (! $isAutoNa && ($dtiSub === null || $dtiSub['required']))
                                <form
                                    method="POST"
                                    action="{{ route('permits-licenses.sites.permits.store', $site) }}"
                                    enctype="multipart/form-data"
                                    class="dd-part-box grid gap-4 bg-white"
                                    x-data="{ pickedFile: '' }"
                                >
                                    @csrf
                                    <input type="hidden" name="permit_type" value="{{ $reqKey }}">

                                    @if ($isMatchingError)
                                        <x-ui.alert variant="error" title="Please fix the following" :messages="$uploadErrors->all()" />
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


                                        <div
                                            class="ui-field-full"
                                            @if (! empty($item['is_lacking'])) data-lacking-upload="{{ $reqKey }}" @endif
                                        >
                                            <x-ui.file-dropzone
                                                class="permit-document-upload"
                                                :id="$fileId"
                                                name="permit_file"
                                                required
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
</div>

@include('permits-licenses.corporate-documents.preview')
