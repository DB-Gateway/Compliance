@php
    $isRenewal = $isRenewal ?? false;
    $accKey = \App\Models\LtoDraftItem::ACCREDITATION_KEY;
    $accSaved = $saved->get($accKey);
    $issuedRenewal = $isRenewal && ($completedRenewal ?? false);
    $accIssued = $issuedRenewal || ! empty($accSaved['files']);
    $checklistComplete = collect($sections)->every(
        fn ($section) => collect($section['items'])->every(
            fn ($item) => $item['key'] === 'confirmation'
                ? $saved->has($item['key'])
                : ! empty($saved->get($item['key'])['files'])
        )
    );
    $accInitiallyLocked = ! $checklistComplete && ! $accIssued;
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

    <div class="dd-parts-stack lto-document-panel" :aria-busy="Boolean(savingPanels['lto-accreditation'])"
        x-data="ltoItem(@js($accKey), @js($accSaved), @js($accDefaults))">
        <form
            method="post"
            enctype="multipart/form-data"
            action="{{ $accSaveAction }}"
            data-lto-item="{{ $accKey }}"
            @submit.prevent="savePanel('lto-accreditation')"
            @lto-save-document="$event.detail.push(save($el, false))"
            @lto-cancel-document="cancelDocument()"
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
                    <div class="dd-part-grid-2" x-show="!accreditationLocked" @if ($accInitiallyLocked) x-cloak @endif>
                        @if ($isRenewal)
                            <x-ui.field label="LTO Accreditation Number" for="lto-accreditation-number">
                                <x-ui.input id="lto-accreditation-number" :value="$accreditation->accreditation_number ?? 'Not recorded'" readonly />
                            </x-ui.field>
                        @else
                            <x-ui.field label="LTO Accreditation Number" for="lto-accreditation-number" required>
                                <x-ui.input
                                    id="lto-accreditation-number"
                                    name="fields[accreditation-number]"
                                    maxlength="120"
                                    required
                                    :disabled="$accInitiallyLocked"
                                    placeholder="e.g. LTO-ACC-2026-00412"
                                    x-model="values['accreditation-number']"
                                    x-bind:disabled="accreditationLocked || panelLocked('lto-accreditation')"
                                />
                            </x-ui.field>
                        @endif

                        <x-ui.field label="Validity Date" for="lto-accreditation-validity" required>
                            <x-ui.input
                                id="lto-accreditation-validity"
                                type="date"
                                name="fields[validity-date]"
                                required
                                :disabled="$accInitiallyLocked"
                                x-model="values['validity-date']"
                                x-bind:disabled="accreditationLocked || panelLocked('lto-accreditation')"
                            />
                        </x-ui.field>
                    </div>

                    <section class="dd-part dd-part-flat dd-document-entry" aria-labelledby="lto-accreditation-certificate-heading">
                        <div class="dd-part-head">
                            <h3 class="dd-part-title" id="lto-accreditation-certificate-heading">LTO Accreditation Certificate</h3>
                        </div>
                        @include('dnd.dealer-development.partials.locked-document-field', [
                            'visibleWhen' => 'accreditationLocked && !accreditationIssued',
                            'label' => 'Upload locked',
                            'lockDescription' => $accLockMessage,
                        ])
                        <x-ui.file-dropzone
                            id="lto-{{ $accKey }}"
                            name="attachments[]"
                            model="attachmentName"
                            title="Upload LTO Accreditation Certificate"
                            upload-label="LTO Accreditation Certificate"
                            formats="PDF, JPG or PNG · max 10 MB"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="dd-dealer-document-upload"
                            x-show="!accreditationLocked || accreditationIssued" x-cloak
                            :replaceable="true"
                            document-style view-action download-icon-only document-uploaded-expression="uploadTime(attachmentRows[0])"
                            :remove-when="$isRenewal ? 'selectedFiles.length' : null"
                            locked-when="accreditationLocked || panelLocked('lto-accreditation')"
                            download-url="(accreditationLocked || panelLocked('lto-accreditation')) && attachmentRows[0]?.url"
                            file-error="error"
                            on-change="selectAttachment($event.target)"
                            on-preview="previewAttachment('LTO Accreditation Certificate')"
                            :on-remove="$isRenewal ? 'clearAttachment()' : 'requestRemoveAttachment(attachmentRows[0], \'LTO Accreditation Certificate\')'"
                        >
                            <x-slot:icon><span x-show="!attachmentName"><x-icons.file-text width="20" height="20" /></span><span x-show="attachmentName" x-cloak><x-icons.file-check width="20" height="20" /></span></x-slot:icon>
                        </x-ui.file-dropzone>
                        <p class="ui-field-hint" x-show="saved.lto_accreditation?.missing_files" x-cloak>
                            The previously uploaded certificate is unavailable.
                        </p>
                        @unless ($isRenewal)
                            <x-permits-licenses.document-history title="LTO Accreditation Certificate"
                                x-show="!accreditationLocked" :x-cloak="$accInitiallyLocked">
                                <x-slot:count>
                                    <span x-text="(saved.lto_accreditation?.document_history ?? []).length">{{ count($accSaved['document_history'] ?? []) }}</span>
                                </x-slot:count>
                                <template x-for="(entry, index) in (saved.lto_accreditation?.document_history ?? [])" :key="index">
                                    <tr>
                                        <td>
                                            <span class="pl-permit-history-file">
                                                <x-icons.file-text width="16" height="16" />
                                                <span x-text="entry.name"></span>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="ui-badge ui-badge-sm"
                                                :class="entry.status === 'Expired' ? 'ui-badge-denied' : 'ui-badge-cancelled'">
                                                <span x-text="entry.status"></span>
                                            </span>
                                        </td>
                                        <td>
                                            <time x-show="entry.validity_date" :datetime="entry.validity_date" x-text="entry.validity_label"></time>
                                            <span x-show="!entry.validity_date">—</span>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="!(saved.lto_accreditation?.document_history ?? []).length">
                                    <td colspan="3" class="text-[var(--ui-ink-muted)]">No previous uploads.</td>
                                </tr>
                            </x-permits-licenses.document-history>
                        @endunless
                    </section>
                    @if ($isRenewal)
                        <p class="ui-field-hint" x-show="accreditationLocked && accreditationIssued" x-cloak>{{ $accLockMessage }}</p>
                    @endif

                    @if ((! $issuedRenewal || $canCorrectRenewal) && ! ($dealerClosed ?? false))
                    <div class="pl-permit-actions-row ui-sticky-section-actions mt-4" x-show="!accreditationLocked" @if ($accInitiallyLocked) x-cloak @endif>
                        <div class="pl-permit-actions-end">
                            <x-ui.button type="button" variant="secondary" size="md" x-cloak
                                x-show="!panelEditing('lto-accreditation')" @click="beginPanelEdit('lto-accreditation')">
                                <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                                Edit
                            </x-ui.button>
                            <x-ui.button type="button" variant="secondary" size="sm" x-cloak
                                x-show="panelEditing('lto-accreditation')" @click="cancelPanelEdit('lto-accreditation')"
                                x-bind:disabled="Boolean(savingPanels['lto-accreditation'])">
                                Cancel
                            </x-ui.button>
                            <x-ui.button type="button" variant="primary" size="sm" x-cloak
                                x-show="panelEditing('lto-accreditation')" @click="savePanel('lto-accreditation')"
                                x-bind:disabled="Boolean(savingPanels['lto-accreditation']) || !panelDirty('lto-accreditation')">
                                <span x-text="savingPanels['lto-accreditation'] ? 'Saving…' : 'Save & Upload'">Save &amp; Upload</span>
                            </x-ui.button>
                        </div>
                    </div>
                    @endif
                </div>
            </fieldset>
        </form>
    </div>
</x-ui.panel>
