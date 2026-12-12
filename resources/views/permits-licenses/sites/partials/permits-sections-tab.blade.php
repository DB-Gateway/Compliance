@php
    $uploadErrors = $errors->getBag('uploadSitePermit');
    $dndHandoffTypes = array_intersect(\App\Models\SitePermit::DND_HANDOFF_TYPES, array_column($businessPrerequisites, 'key'));
    $panelDecisions = collect($businessPrerequisites)
        ->filter(fn ($doc) => $doc['eval']['can_decide'] && $doc['eval']['can_mark_na'])
        ->keyBy('key');
    $cgli = $evaluation['dti_renewal']['cgli'];
    if ($cgli['required']) {
        $cgliKey = \App\Models\SitePermit::TYPE_CGLI_INSURANCE;
        $panelDecisions->put($cgliKey, [
            'key' => $cgliKey,
            'label' => \App\Models\SitePermit::TYPES[$cgliKey],
            'is_not_applicable' => $cgli['optional'],
        ]);
    }
    $businessPermitPackage = $site->currentBusinessPermitPackage();
    $recordedBusinessPermitStatus = \App\Services\PermitsLicenses\PermitLifecycle::recordedBusinessPermitStatus($site);
    $lifecycleStatusExpression = static function (string $id, string $status) use ($recordedBusinessPermitStatus): string {
        $js = \Illuminate\Support\Js::class;
        if ($id === 'business-permit') {
            return 'businessPermitStatus('.$js::from($recordedBusinessPermitStatus).')';
        }

        $key = $id === 'insurance' ? \App\Models\SitePermit::TYPE_CGLI_INSURANCE : null;

        return 'checklistStatus('.$js::from($status).', '.$js::from($id).', '.$js::from($key).')';
    };
    $lifecycleStatuses = \App\Services\PermitsLicenses\PermitLifecycle::forSite($site, $evaluation);
    $initialActiveStep = $initialActivePermitStep ?? 'business-permit';

    $workspaceConfig = [
        'steps' => collect($permitSteps)->map(fn ($s) => [
            'id' => $s['id'],
            'status' => $s['status'],
            'optional' => (bool) ($s['optional'] ?? false),
        ])->values()->all(),
        'initialActiveStep' => $initialActiveStep,
        'checklistStorageKey' => 'gw-cms:permit-checklist:'.auth()->id().':'.$site->getKey(),
        'defaultPermitType' => old('permit_type', \App\Models\SitePermit::TYPE_LEASE_CONTRACT),
        'bpReady' => (bool) $evaluation['ready_for_business_permit'],
    ];
@endphp

<div
    class="grid w-full min-w-0 gap-4"
    @invalid.capture="showPermitValidation($event.target.form)"
    @input="updatePermitValidation($event.target.form)"
    @change="updatePermitValidation($event.target.form)"
    data-permit-steps="{{ json_encode($workspaceConfig['steps']) }}"
    x-data="sitePermitsWorkspace(@js($workspaceConfig))"
    @click.window="if (!$event.target.closest('.pl-permits-main .ui-panel, [data-lifecycle-step]')) activeLifecycleStep = null"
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

    <div class="pl-permits-workspace pl-site-permits-workspace">
        {{-- Left / Main Column: Compact Existing GW-CMS Dossier Panels --}}
        <div class="pl-permits-main">
            <x-ui.panel variant="dossier"
                id="section-business-permit"
                class="dd-section-panel"
                x-bind:class="sectionPanelClasses('business-permit')"
                @click="activeLifecycleStep = 'business-permit'"
                @focusin="activeLifecycleStep = 'business-permit'"
                title="Business Permit"
                title-id="business-permit-heading"
            >
                <x-slot:icon>
                    <x-icons.scroll-text width="18" height="18" />
                </x-slot:icon>

                <x-slot:actions>
                    @include('permits-licenses.sites.partials.business-permit-status-badge', ['badgeId' => 'bp-checklist-status', 'inPanelHeader' => true])
                </x-slot:actions>

                @foreach (['startBusinessPermit', 'recordBusinessPermit'] as $bag)
                    @if ($errors->getBag($bag)->any())
                        <x-ui.alert data-business-permit-error variant="error" title="Business Permit could not be saved" :messages="$errors->getBag($bag)->all()" class="mb-3" />
                    @endif
                @endforeach

                <div id="bp-record-controls" data-ready="{{ (int) $evaluation['ready_for_business_permit'] }}">
                    @include('permits-licenses.sites.partials.business-permit-package', ['locked' => ! $evaluation['ready_for_business_permit']])
                </div>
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
                    @click="activeLifecycleStep = '{{ $section['id'] }}'"
                    @focusin="activeLifecycleStep = '{{ $section['id'] }}'"
                    :title="$section['title']"
                    title-id="{{ $section['id'] }}-heading"
                >
                    <x-slot:icon>
                        <x-dynamic-component :component="'icons.'.$section['icon']" width="18" height="18" />
                    </x-slot:icon>

                    <x-slot:actions>
                        @if ($singleItem && ($decision = $panelDecisions->get($singleItem['key'])))
                            @include('permits-licenses.sites.partials.checklist-decision', [
                                'doc' => $decision,
                                'optional' => $decision['is_not_applicable'],
                                'decisionReturnSection' => $section['id'],
                            ])
                        @endif
                        <div class="pl-permit-panel-badges pl-permit-header-badges" id="permit-panel-actions-{{ $section['id'] }}">
                            @if ($singlePermit && $singlePermit->requiresAddressCheck() && filled($singlePermit->printed_address))
                                @if ($singlePermit->isAddressCleared())
                                    <x-ui.badge variant="resolved" size="sm">Address Matched</x-ui.badge>
                                @else
                                    <x-ui.badge variant="danger" size="sm">Address Review</x-ui.badge>
                                @endif
                            @endif

                            @include('permits-licenses.sites.partials.lifecycle-status-badge', [
                                'visibleStatus' => $lifecycleStatuses[$section['id']],
                                'statusExpression' => $lifecycleStatusExpression($section['id'], $lifecycleStatuses[$section['id']]),
                            ])
                        </div>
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

                                $expiringSoon = ($evalItem['expiring_soon'] ?? false) || ($dtiSub['expiring_soon'] ?? false);
                                $denrExpiring = $section['id'] === 'denr' && $item['status'] === 'valid' && $expiringSoon;
                                $itemBadge = match ($denrExpiring ? 'expiring_soon' : $item['status']) {
                                    'expiring_soon' => ['variant' => 'in-progress', 'label' => 'Expiring Soon'],
                                    'valid' => ['variant' => 'resolved', 'label' => 'Valid'],
                                    'not_applicable' => ['variant' => 'neutral', 'label' => 'Optional'],
                                    'expired' => ['variant' => 'danger', 'label' => 'Expired'],
                                    'address_pending' => ['variant' => 'danger', 'label' => 'Pending Address Review'],
                                    'locked' => ['variant' => 'neutral', 'label' => 'Locked until DTI is complete'],
                                    'rating_needed' => ['variant' => 'danger', 'label' => 'Rating Needed'],
                                    'missing' => ['variant' => 'danger', 'label' => 'Missing'],
                                    'incomplete' => ['variant' => 'in-progress', 'label' => 'Incomplete'],
                                    default => ['variant' => 'pending', 'label' => 'Undecided'],
                                };

                            @endphp

                            <section
                                class="pl-permit-subpart"
                                id="permit-item-{{ $reqKey }}"
                                @if ($multipleItems) aria-label="{{ $item['title'] }}" @else aria-labelledby="{{ $section['id'] }}-heading" @endif
                            >
                                @if ($multipleItems)
                                    <div class="pl-permit-subpart-head">
                                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                                            <h3 class="pl-permit-subpart-title">{{ $item['title'] }}</h3>
                                            @if ($decision = $panelDecisions->get($reqKey))
                                                @include('permits-licenses.sites.partials.checklist-decision', [
                                                    'doc' => $decision,
                                                    'optional' => $decision['is_not_applicable'],
                                                    'decisionReturnSection' => $section['id'],
                                                ])
                                            @endif
                                        </div>
                                        <div class="pl-permit-panel-badges">
                                            @unless ($reqKey === \App\Models\SitePermit::TYPE_CGLI_INSURANCE && $item['status'] === 'missing')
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
                                            @endunless
                                            @if ($section['id'] !== 'denr' && $expiringSoon)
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
                                        @if ($permit) data-saved-permit @endif
                                        @focusin="startChecklistDocument($event, '{{ $section['id'] }}', '{{ $reqKey }}')"
                                        @change="startChecklistDocument($event, '{{ $section['id'] }}', '{{ $reqKey }}')"
                                        @submit.prevent="submitPermitForm($event, '{{ $section['id'] }}', '{{ $reqKey }}')"
                                        x-data="{
                                            editing: @js($permit === null || $isMatchingError),
                                            expiry: @js($isMatchingError ? old('expiry_date') : ($permit?->expiry_date?->toDateString() ?? '')),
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

                                        <div class="pl-permit-entry-row">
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
                                                        <span>Validity Date</span>
                                                        @if ($item['expiry_required'])
                                                            <span class="ui-field-required" aria-hidden="true">*</span>
                                                        @endif
                                                    </label>
                                                    <x-ui.dnd-date-input
                                                        :id="$validityId"
                                                        model="expiry"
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

                                            <x-permits-licenses.permit-file-field
                                                label="Permit File"
                                                :id="$fileId"
                                                name="permit_file"
                                                required
                                                :input-required="! $hasStoredFile"
                                                :title="'Upload '.$item['document']"
                                                model="pickedFile"
                                                :on-preview="'previewPermitFile('.\Illuminate\Support\Js::from($fileId).', previewUrl, downloadUrl, '.\Illuminate\Support\Js::from($item['title'].' — '.$site->operating_name).', pickedFile)'"
                                                :on-change="'if ($event.target.files.length) { pickedFile = $event.target.files[0].name; keepExisting = false; $event.target.required = false; }'"
                                                :on-remove="'clearLocalPreview('.\Illuminate\Support\Js::from($fileId).'); pickedFile = \'\'; keepExisting = false; const el = document.getElementById('.\Illuminate\Support\Js::from($fileId).'); if (el) { el.value = \'\'; el.required = true; }'"
                                            />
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


                                        <div class="pl-permit-actions-end" x-show="editing" x-cloak>
                                            <x-ui.button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                class="w-40"
                                                x-show="hasSavedPermit"
                                                @click="
                                                    const form = $el.form;
                                                    form.reset();
                                                    form.elements.permit_file.required = !hasStoredFile;
                                                    clearLocalPreview({{ \Illuminate\Support\Js::from($fileId) }});
                                                    pickedFile = savedFile;
                                                    keepExisting = hasStoredFile;
                                                    editing = false;
                                                "
                                            >
                                                <x-slot:icon><x-icons.x width="14" height="14" /></x-slot:icon>
                                                Cancel
                                            </x-ui.button>

                                            <x-ui.button
                                                type="submit"
                                                variant="primary"
                                                size="sm"
                                                class="w-40"
                                            >
                                                <x-slot:icon>
                                                    @if ($permit)
                                                        <x-icons.save width="14" height="14" />
                                                    @else
                                                        <x-icons.upload width="14" height="14" />
                                                    @endif
                                                </x-slot:icon>
                                                {{ $permit ? 'Save Changes' : 'Save & Upload' }}
                                            </x-ui.button>
                                        </div>
                                    </form>
                                @endif
                            </section>
                        @endforeach
                    </div>
                    <div class="pl-permit-actions-end pl-permit-panel-edit mt-2">
                        <x-ui.button type="button" variant="secondary" size="sm" class="w-40"
                            aria-label="Edit {{ $section['title'] }}"
                            @click="editPermitPanel($el.closest('.ui-panel'))">
                            <x-slot:icon><x-icons.pencil width="14" height="14" /></x-slot:icon>
                            Edit
                        </x-ui.button>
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
            <form method="POST" action="{{ route('permits-licenses.sites.permits.store', $site) }}" enctype="multipart/form-data" class="grid gap-4"
                @focusin="if ($event.target.name !== 'permit_type') startChecklistDocument($event, 'dnd-requirements', permitType)"
                @change="if ($event.target.name !== 'permit_type') startChecklistDocument($event, 'dnd-requirements', permitType)">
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
