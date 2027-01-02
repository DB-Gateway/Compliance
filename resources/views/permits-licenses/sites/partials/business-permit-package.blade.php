@php
    $packageErrors = $errors->getBag('recordBusinessPermit');
    $record = $businessPermitPackage;
    $issued = $record?->isIssued() ?? false;
    $locked = ! $issued && $locked;
    $previous = fn ($key, $fallback = '') => $packageErrors->any() && is_scalar(old($key)) ? old($key) : ($record?->{$key} ?? $fallback);
    $validUntil = old('printed_expiry_date', $record?->printed_expiry_date?->toDateString() ?? ($record?->permit_year ?? now('Asia/Manila')->year).'-12-31');
    $initialCtc = $previous('ctc_status', 'pending');
    $savedFiles = [];
    foreach (['permit', 'receipt', 'ctc'] as $kind) {
        if ($record?->getAttribute($kind.'_file_path')) {
            $savedFiles[$kind] = [
                'name' => $record->getAttribute($kind.'_original_file_name') ?: 'Attached file',
                'url' => route('permits-licenses.sites.business-permits.download', [$site, $record, $kind]),
            ];
        }
    }
    $ctcLocked = $locked || $initialCtc !== 'obtained';
@endphp

<form method="POST" enctype="multipart/form-data"
    @submit.prevent="submitPermitForm($event, 'business-permit', 'business-permit')"
    @focusin="startChecklistDocument($event, 'business-permit', 'business-permit')"
    @change="startChecklistDocument($event, 'business-permit', 'business-permit')"
    action="{{ route('permits-licenses.sites.business-permits.record', $site) }}"
    class="pl-permit-form mt-3 border-t border-[var(--ui-divider)] pt-3 {{ $locked ? 'is-locked' : '' }}"
    :class="{ 'is-locked': !packageReady, 'is-readonly': !editing }"
    data-bp-locked="{{ $locked ? 'true' : 'false' }}"
    :data-bp-locked="packageReady ? 'false' : 'true'"
    x-data="{
        get packageReady() { return @js($issued) || this.bpReady },
        editing: @js(! $issued && ! $dealerClosed),
        permitNumber: @js($previous('issued_permit_number')),
        validity: @js($validUntil),
        ctc: @js($initialCtc),
        savedFiles: @js($savedFiles),
        permitFile: @js($savedFiles['permit']['name'] ?? ''),
        receiptFile: @js($savedFiles['receipt']['name'] ?? ''),
        ctcFile: @js($savedFiles['ctc']['name'] ?? ''),
        get businessPermitComplete() {
            return Boolean(
                String(this.permitNumber || '').trim()
                && String(this.validity || '').trim()
                && String(this.permitFile || '').trim()
            );
        },
    }">
    @csrf
    <input type="hidden" name="save_progress" value="1">
    @foreach (array_keys($savedFiles) as $kind)
        <input type="hidden" name="remove_files[]" value="{{ $kind }}" disabled
            x-bind:disabled="!editing || !!{{ $kind }}File">
    @endforeach
    @if ($issued)
        <input type="hidden" name="issued_id" value="{{ $record->id }}">
    @elseif ($record)
        <input type="hidden" name="draft_id" value="{{ $record->id }}">
    @endif

    <fieldset class="pl-permit-fieldset" @disabled($locked) :disabled="!packageReady">
        <div class="pl-business-permit-sections">
            {{-- Section 1: Business Permit --}}
            <section class="pl-permit-subpart" id="bp-section-permit" aria-label="Business Permit">
                <div class="pl-permit-subpart-head">
                    <h3 class="font-semibold">Business Permit</h3>
                </div>

                <div
                    class="pl-section-locked-line"
                    data-bp-locked-info
                    x-show="!packageReady"
                    @if (! $locked) x-cloak @endif
                >
                    <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
                    <span>Complete the Compliance checklist to unlock Business Permit fields.</span>
                </div>

                <div class="pl-permit-form" x-show="packageReady" x-transition.opacity.duration.200ms @if ($locked) x-cloak @endif>
                    <div class="pl-permit-entry-row">
                        <x-ui.field label="Business Permit Number" for="bp-package-number" name="issued_permit_number" error-bag="recordBusinessPermit" required>
                            <x-ui.input id="bp-package-number" name="issued_permit_number" x-model="permitNumber" x-bind:disabled="!editing" maxlength="120" placeholder="BP-{{ $currentYear }}-XXXX" error-bag="recordBusinessPermit" :value="$previous('issued_permit_number')" />
                        </x-ui.field>

                        <x-ui.field label="Validity Date" for="bp-package-validity" name="printed_expiry_date" error-bag="recordBusinessPermit" required>
                            <x-ui.dnd-date-input id="bp-package-validity" name="printed_expiry_date" x-bind:disabled="!editing" :value="$validUntil" model="validity" />
                        </x-ui.field>

                        <x-permits-licenses.permit-file-field
                            label="Permit File"
                            required
                            id="bp-package-file"
                            name="permit_file"
                            title="Upload Business Permit"
                            model="permitFile"
                            on-preview="previewPermitFile('bp-package-file', savedFiles.permit?.url ? savedFiles.permit.url + '?preview=1' : '', savedFiles.permit?.url, 'Business Permit', permitFile)"
                            on-change="if ($event.target.files.length) { permitFile = $event.target.files[0].name; }"
                            on-remove="clearLocalPreview('bp-package-file'); permitFile = ''; document.getElementById('bp-package-file').value = '';"
                        />
                    </div>
                </div>
            </section>

            {{-- Section 2: Business Permit Receipt --}}
            <section class="pl-permit-subpart" id="bp-section-receipt" aria-label="Business Permit Receipt">
                <div class="pl-permit-subpart-head">
                    <h3 class="font-semibold">Business Permit Receipt</h3>
                </div>

                <div
                    class="pl-section-locked-line"
                    data-bp-locked-info
                    x-show="!packageReady"
                    @if (! $locked) x-cloak @endif
                >
                    <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
                    <span>Complete the Compliance checklist to unlock Business Permit Receipt fields.</span>
                </div>

                <div
                    class="pl-section-locked-line"
                    x-show="packageReady && !businessPermitComplete"
                    x-cloak
                >
                    <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
                    <span>Complete the Business Permit details above to unlock Receipt fields.</span>
                </div>

                <fieldset class="pl-permit-form min-w-0 border-0 p-0 m-0" x-show="packageReady" x-bind:disabled="!editing || !businessPermitComplete" x-transition.opacity.duration.200ms @if ($locked) x-cloak @endif>
                    <div class="pl-permit-entry-row">
                        <x-ui.field label="Official Receipt Number" for="bp-package-receipt" name="receipt_number" error-bag="recordBusinessPermit" :required="true">
                            <x-ui.input id="bp-package-receipt" name="receipt_number" x-bind:disabled="!editing || !businessPermitComplete" maxlength="120" placeholder="OR #" error-bag="recordBusinessPermit" :value="$previous('receipt_number')" />
                        </x-ui.field>

                        <x-permits-licenses.permit-file-field
                            label="Receipt File"
                            id="bp-package-receipt-file"
                            name="receipt_file"
                            title="Upload Business Permit Receipt"
                            model="receiptFile"
                            :required="true"
                            on-preview="previewPermitFile('bp-package-receipt-file', savedFiles.receipt?.url ? savedFiles.receipt.url + '?preview=1' : '', savedFiles.receipt?.url, 'Business Permit Receipt', receiptFile)"
                            on-change="if ($event.target.files.length) { receiptFile = $event.target.files[0].name; }"
                            on-remove="clearLocalPreview('bp-package-receipt-file'); receiptFile = ''; document.getElementById('bp-package-receipt-file').value = '';"
                        />
                    </div>
                </fieldset>
            </section>

            {{-- Section 3: CTC Business Permit --}}
            <section class="pl-permit-subpart" id="bp-section-ctc" aria-label="CTC Business Permit">
                <div class="pl-permit-subpart-head">
                    <h3 class="font-semibold">CTC Business Permit</h3>
                </div>

                <div
                    class="pl-section-locked-line"
                    data-bp-locked-info
                    x-show="!packageReady"
                    @if (! $locked) x-cloak @endif
                >
                    <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
                    <span>Complete the Compliance checklist to unlock CTC Business Permit fields.</span>
                </div>

                <div
                    class="pl-section-locked-line"
                    x-show="packageReady && !businessPermitComplete"
                    x-cloak
                >
                    <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
                    <span>Complete the Business Permit details above to unlock CTC fields.</span>
                </div>

                <fieldset class="pl-permit-form pl-permit-entry-row min-w-0 border-0 p-0 m-0" x-show="packageReady" x-bind:disabled="!editing || !businessPermitComplete" x-transition.opacity.duration.200ms @if ($locked) x-cloak @endif>
                    <div id="bp-package-ctc" class="ui-field min-w-0" role="group" aria-labelledby="bp-ctc-question">
                        <span id="bp-ctc-question" class="ui-field-label">
                            Is CTC Business Permit Secured?
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </span>
                        <input type="hidden" name="ctc_status" value="{{ $initialCtc }}" :value="ctc">
                        <div class="pl-ctc-choices flex items-center gap-2">
                            @foreach (['obtained' => 'Yes', 'pending' => 'No'] as $value => $label)
                                <button type="button" x-bind:disabled="!editing" class="pl-ctc-choice text-sm font-semibold leading-snug" data-choice="{{ $value }}"
                                    aria-pressed="{{ $initialCtc === $value ? 'true' : 'false' }}"
                                    :aria-pressed="ctc === '{{ $value }}' ? 'true' : 'false'"
                                    @click="ctc = '{{ $value }}'; if (ctc === 'pending') { clearLocalPreview('bp-package-ctc-file'); ctcFile = savedFiles.ctc?.name || ''; document.getElementById('bp-package-ctc-file').value = ''; }">
                                    <x-icons.check width="13" height="13" aria-hidden="true" />
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                        <p class="ui-field-hint" x-show="ctc !== 'obtained'" x-cloak>Select Yes to unlock the upload.</p>
                    </div>

                    <fieldset
                        class="pl-permit-ctc-fieldset min-w-0"
                        data-bp-ctc-upload
                        @disabled($ctcLocked)
                        @if ($dealerClosed) x-bind:disabled="!packageReady || !editing || !businessPermitComplete || ctc !== 'obtained'" @else x-bind:disabled="!packageReady || !businessPermitComplete || ctc !== 'obtained'" @endif
                    >
                        <x-permits-licenses.permit-file-field
                            label="CTC File"
                            id="bp-package-ctc-file"
                            name="ctc_file"
                            title="Upload CTC Business Permit"
                            model="ctcFile"
                            :required="true"
                            on-preview="previewPermitFile('bp-package-ctc-file', savedFiles.ctc?.url ? savedFiles.ctc.url + '?preview=1' : '', savedFiles.ctc?.url, 'Certified True Copy (CTC)', ctcFile)"
                            on-change="if ($event.target.files.length) { ctcFile = $event.target.files[0].name; }"
                            on-remove="clearLocalPreview('bp-package-ctc-file'); ctcFile = ''; document.getElementById('bp-package-ctc-file').value = '';"
                        />
                    </fieldset>
                </fieldset>
            </section>
        </div>

    </fieldset>

    <div class="mt-3">
        @include('permits-licenses.sites.partials.permit-document-history', [
            'permitType' => 'business_permit',
            'title' => 'Business Permit',
            'versions' => collect(),
            'permit' => null,
            'showEmpty' => true,
        ])
    </div>

    @unless ($dealerClosed)
    <div class="pl-permit-actions-row ui-sticky-section-actions mt-4" x-show="packageReady">
        <div class="pl-permit-actions-end">
            @if ($issued)
                <x-ui.button type="button" variant="secondary" size="md" data-permit-edit-button x-show="!editing" @click="editing = true; resetReadonlyClicks()" x-cloak>
                    <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                    Edit
                </x-ui.button>
                <x-ui.button type="button" variant="secondary" size="sm" x-show="editing" x-cloak
                    @click="
                        $el.form.reset();
                        validity = {{ \Illuminate\Support\Js::from($validUntil) }};
                        ctc = {{ \Illuminate\Support\Js::from($initialCtc) }};
                        for (const input of $el.form.querySelectorAll('input[type=file]')) clearLocalPreview(input.id);
                        permitFile = savedFiles.permit?.name || '';
                        receiptFile = savedFiles.receipt?.name || '';
                        ctcFile = savedFiles.ctc?.name || '';
                        editing = false;
                    ">
                    Cancel
                </x-ui.button>
            @endif
            <x-ui.button type="submit" variant="primary" size="sm" x-show="editing" x-cloak>
                {{ $issued ? 'Save Changes' : 'Save' }}
            </x-ui.button>
        </div>
    </div>
    @endunless
</form>
