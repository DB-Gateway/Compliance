@php
    $isRenewal = $isRenewal ?? false;
    $accKey = \App\Models\LtoDraftItem::ACCREDITATION_KEY;
    $accSaved = $saved->get($accKey);
    $accIssued = ! empty($accSaved['files']);
    $checklistComplete = collect($sections)->every(
        fn ($section) => collect($section['items'])->every(
            fn ($item) => $item['key'] === 'confirmation'
                ? $saved->has($item['key'])
                : ! empty($saved->get($item['key'])['files'])
        )
    );
    $accInitiallyLocked = ! $checklistComplete && ($isRenewal || ! $accIssued);
    $accVisibleStatus = $accInitiallyLocked ? 'locked' : ($accIssued ? 'issued' : 'not-started');
    $accBadges = [
        'locked' => ['label' => 'Locked', 'variant' => 'neutral', 'icon' => 'lock-keyhole'],
        'not-started' => ['label' => 'Not Started', 'variant' => 'neutral', 'icon' => null],
        'pending' => ['label' => 'Pending', 'variant' => 'in-progress', 'icon' => 'clock'],
        'issued' => ['label' => 'Issued', 'variant' => 'resolved', 'icon' => null],
    ];
    $accDefaults = ['accreditation-number' => '', 'validity-date' => ''];
    $accSaveAction = $isRenewal
        ? route('sales-support.renewals.save', [$accreditation, $accKey, 'cycle' => $renewalCycle])
        : route('sales-support.applications.save', ['item' => $accKey, 'dealer' => $dealership['reference_code']]);
    $accLockMessage = $isRenewal
        ? 'Complete all four renewal checklist sections to unlock the upload and validity date.'
        : 'Complete the LTO Application checklist to unlock the upload.';
@endphp

<x-ui.panel
    variant="dossier"
    id="section-lto-accreditation"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="{
        'is-selected': activeSection === 'lto-accreditation',
        'is-completed-section': accreditationStatus === 'issued',
        'is-incomplete-section': accreditationStatus === 'pending'
    }"
    @pointerdown.capture="activateSection('lto-accreditation')"
    @focusin="activateSection('lto-accreditation')"
    title="LTO Accreditation"
    title-id="lto-accreditation-heading"
    tabindex="-1"
>
    <x-slot:icon>
        <x-icons.award width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span class="pl-permit-panel-badges"
            data-lto-accreditation-status="{{ $accVisibleStatus }}"
            :data-lto-accreditation-status="accreditationStatus">
            @foreach ($accBadges as $statusKey => $badge)
                <span x-show="accreditationStatus === @js($statusKey)"
                    @if ($statusKey !== $accVisibleStatus) x-cloak @endif>
                    <x-ui.badge :variant="$badge['variant']" size="sm" :dot="$statusKey === 'issued'">
                        @if ($badge['icon'])
                            <x-dynamic-component :component="'icons.'.$badge['icon']" width="12" height="12" aria-hidden="true" />
                        @endif
                        {{ $badge['label'] }}
                    </x-ui.badge>
                </span>
            @endforeach
        </span>
    </x-slot:actions>

    <div class="dd-parts-stack" :aria-busy="Boolean(savingPanels['lto-accreditation'])"
        x-data="ltoItem(@js($accKey), @js($accSaved), @js($accDefaults))">
        <form
            method="post"
            enctype="multipart/form-data"
            action="{{ $accSaveAction }}"
            data-lto-item="{{ $accKey }}"
            @submit.prevent="savePanel('lto-accreditation')"
            @lto-save-document="$event.detail.push(save($el, false))"
            @invalid.capture="showValidationToast($event)"
            @input="trackFieldInput($event)"
            class="pl-permit-form {{ $accInitiallyLocked ? 'is-locked' : '' }}"
            :class="{ 'is-locked': accreditationLocked, 'is-readonly': !panelEditing('lto-accreditation') }"
            data-lto-accreditation-locked="{{ $accInitiallyLocked ? 'true' : 'false' }}"
            :data-lto-accreditation-locked="accreditationLocked ? 'true' : 'false'"
            :aria-busy="busy"
        >
            @csrf
            <fieldset class="pl-permit-fieldset" @disabled($accInitiallyLocked && ! $accIssued)
                :disabled="accreditationLocked && !accreditationIssued">
                <div class="pl-permit-form">
                    <div class="pl-permit-grid-2">
                        @if ($isRenewal)
                            <x-ui.field label="LTO Accreditation Number" for="lto-accreditation-number">
                                <x-ui.input id="lto-accreditation-number" :value="$accreditation->accreditation_number ?? 'Not recorded'" readonly />
                            </x-ui.field>
                        @else
                        <x-ui.field label="LTO Accreditation Number" for="lto-accreditation-number" required>
                            <div class="pl-lockable-input {{ $accInitiallyLocked ? 'is-locked' : '' }}" :class="{ 'is-locked': accreditationLocked }">
                                <x-ui.input
                                    id="lto-accreditation-number"
                                    name="fields[accreditation-number]"
                                    maxlength="120"
                                    required
                                    placeholder="e.g. LTO-ACC-2026-00412"
                                    x-model="values['accreditation-number']"
                                    x-bind:disabled="accreditationLocked || panelLocked('lto-accreditation')"
                                />
                                <span
                                    class="pl-input-lock-icon"
                                    x-show="accreditationLocked"
                                    @if (! $accInitiallyLocked) x-cloak @endif
                                    aria-hidden="true"
                                >
                                    <x-icons.lock-keyhole width="14" height="14" />
                                </span>
                            </div>
                        </x-ui.field>
                        @endif

                        <x-ui.field label="Validity Date" for="lto-accreditation-validity" required>
                            <div class="pl-lockable-input {{ $accInitiallyLocked ? 'is-locked' : '' }}" :class="{ 'is-locked': accreditationLocked }">
                                <x-ui.input
                                    id="lto-accreditation-validity"
                                    type="date"
                                    name="fields[validity-date]"
                                    required
                                    :disabled="$accInitiallyLocked"
                                    x-model="values['validity-date']"
                                    x-bind:disabled="accreditationLocked || panelLocked('lto-accreditation')"
                                />
                                <span
                                    class="pl-input-lock-icon"
                                    x-show="accreditationLocked"
                                    @if (! $accInitiallyLocked) x-cloak @endif
                                    aria-hidden="true"
                                >
                                    <x-icons.lock-keyhole width="14" height="14" />
                                </span>
                            </div>
                        </x-ui.field>
                    </div>

                    <div class="pl-lockable-dropzone" :class="{ 'is-locked': accreditationLocked }">
                        <x-ui.file-dropzone
                            id="lto-{{ $accKey }}"
                            name="attachments[]"
                            model="attachmentName"
                            title="Upload LTO Accreditation Certificate"
                            formats="PDF, JPG or PNG · max 10 MB"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="permit-document-upload"
                            :replaceable="true"
                            :remove-when="$isRenewal ? 'selectedFiles.length' : null"
                            locked-when="accreditationLocked || panelLocked('lto-accreditation')"
                            file-error="error"
                            on-change="selectAttachment($event.target)"
                            on-preview="previewAttachment('LTO Accreditation Certificate')"
                            :on-remove="$isRenewal ? 'clearAttachment()' : 'removeAttachment()'"
                        />
                        <div
                            class="pl-dropzone-lock-overlay"
                            x-show="accreditationLocked && !accreditationIssued"
                            x-transition.opacity.duration.200ms
                            @if (! $accInitiallyLocked || $accIssued) x-cloak @endif
                        >
                            <span class="dd-dropzone-icon" aria-hidden="true"><x-icons.lock-keyhole width="20" height="20" /></span>
                            <span class="dd-dropzone-title">Upload locked</span>
                            <span class="dd-dropzone-sub">{{ $accLockMessage }}</span>
                        </div>
                    </div>
                    @if ($isRenewal)
                        <p class="ui-field-hint" x-show="accreditationLocked && accreditationIssued" x-cloak>{{ $accLockMessage }}</p>
                    @endif

                    <div class="pl-permit-actions-row mt-4" x-show="!accreditationLocked" @if ($accInitiallyLocked) x-cloak @endif>
                        <div class="pl-permit-actions-end">
                            <x-ui.button type="button" variant="secondary" size="sm" x-cloak
                                x-show="!panelEditing('lto-accreditation')" @click="beginPanelEdit('lto-accreditation')">
                                <x-icons.pencil width="15" height="15" /> Edit
                            </x-ui.button>
                            <x-ui.button type="button" variant="primary" size="sm" x-cloak
                                x-show="panelEditing('lto-accreditation')" @click="savePanel('lto-accreditation')"
                                x-bind:disabled="Boolean(savingPanels['lto-accreditation']) || !panelDirty('lto-accreditation')">
                                <x-icons.upload width="13" height="13" />
                                <span x-text="savingPanels['lto-accreditation'] ? 'Saving…' : 'Save & Upload'">Save &amp; Upload</span>
                            </x-ui.button>
                        </div>
                    </div>
                </div>
            </fieldset>
        </form>
    </div>
</x-ui.panel>
