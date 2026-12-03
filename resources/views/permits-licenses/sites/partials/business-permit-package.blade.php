@php
    $packageErrors = $errors->getBag('recordBusinessPermit');
    $record = $site->currentBusinessPermitPackage();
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
    action="{{ route('permits-licenses.sites.business-permits.record', $site) }}"
    class="pl-permit-form mt-3 border-t border-[var(--ui-divider)] pt-3 {{ $locked ? 'is-locked' : '' }}"
    :class="{ 'is-locked': !packageReady, 'is-readonly': !editing }"
    data-bp-locked="{{ $locked ? 'true' : 'false' }}"
    :data-bp-locked="packageReady ? 'false' : 'true'"
    x-data="{
        get packageReady() { return @js($issued) || this.bpReady },
        editing: @js(! $issued),
        validity: @js($validUntil),
        ctc: @js($initialCtc),
        savedFiles: @js($savedFiles),
        permitFile: @js($savedFiles['permit']['name'] ?? ''),
        receiptFile: @js($savedFiles['receipt']['name'] ?? ''),
        ctcFile: @js($savedFiles['ctc']['name'] ?? ''),
    }">
    @csrf
    <input type="hidden" name="save_progress" value="1">
    @if ($issued)
        <input type="hidden" name="issued_id" value="{{ $record->id }}">
    @elseif ($record)
        <input type="hidden" name="draft_id" value="{{ $record->id }}">
    @endif

    <fieldset class="pl-permit-fieldset" @disabled($locked) :disabled="!packageReady">
        <div class="dd-parts-stack">
            {{-- Section 1: Business Permit --}}
            <section class="pl-permit-subpart" id="bp-section-permit" aria-label="Business Permit">
                <div class="pl-permit-subpart-head">
                    <h3 class="font-semibold">Business Permit</h3>
                    <span class="inline-flex items-center">
                        <span x-show="!packageReady" @if (! $locked) x-cloak @endif>
                            <x-ui.badge variant="neutral" size="sm" data-bp-lock-badge>
                                <x-icons.lock-keyhole width="12" height="12" class="inline-block align-middle" aria-hidden="true" />
                                Locked
                            </x-ui.badge>
                        </span>
                        <span x-show="packageReady" @if ($locked) x-cloak @endif>
                            <x-ui.badge variant="resolved" size="sm" :dot="true" data-bp-open-badge>
                                {{ $issued ? 'Issued' : 'Ready to record' }}
                            </x-ui.badge>
                        </span>
                    </span>
                </div>

                <div
                    class="pl-section-locked-line"
                    data-bp-locked-info
                    x-show="!packageReady"
                    @if (! $locked) x-cloak @endif
                >
                    <x-icons.lock-keyhole width="14" height="14" class="shrink-0" aria-hidden="true" />
                    <span>Complete the Business Permit checklist to unlock Business Permit fields.</span>
                </div>

                <div class="pl-permit-form" x-show="packageReady" x-transition.opacity.duration.200ms @if ($locked) x-cloak @endif>
                    <div class="pl-permit-grid-2">
                        <x-ui.field label="Business Permit Number" for="bp-package-number" required>
                            <x-ui.input id="bp-package-number" name="issued_permit_number" x-bind:disabled="!editing" maxlength="120" placeholder="e.g. BP-2026-00412" :value="$previous('issued_permit_number')" />
                        </x-ui.field>

                        <x-ui.field label="Validity Date" for="bp-package-validity">
                            <x-ui.input id="bp-package-validity" name="printed_expiry_date" x-bind:disabled="!editing" type="date" :value="$validUntil" x-model="validity" />
                            <label x-show="validity && validity !== validity.slice(0, 4) + '-12-31'" x-cloak class="mt-1.5 flex items-center gap-2 text-xs">
                                <input name="expiry_override_confirmed" x-bind:disabled="!editing" type="checkbox" value="1" @checked($previous('expiry_override_confirmed'))>
                                I confirm this date matches the printed permit.
                            </label>
                        </x-ui.field>
                    </div>

                    <x-ui.file-dropzone
                        replaceable
                        id="bp-package-file"
                        name="permit_file"
                        title="Upload Business Permit"
                        model="permitFile"
                        x-show="editing || permitFile"
                        accept=".pdf,.jpg,.jpeg,.png"
                        formats="PDF, PNG or JPEG up to 10 MB"
                        :full="false"
                        on-preview="previewPermitFile('bp-package-file', savedFiles.permit?.url ? savedFiles.permit.url + '?preview=1' : '', savedFiles.permit?.url, 'Business Permit', permitFile)"
                        on-change="if ($event.target.files.length) { permitFile = $event.target.files[0].name; }"
                        on-remove="clearLocalPreview('bp-package-file'); permitFile = savedFiles.permit?.name || ''; const el = document.getElementById('bp-package-file'); if (el) el.value = '';"
                    />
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
                    <span>Complete the Business Permit checklist to unlock Business Permit Receipt fields.</span>
                </div>

                <div class="pl-permit-form" x-show="packageReady" x-transition.opacity.duration.200ms @if ($locked) x-cloak @endif>
                    <div class="pl-permit-grid-2">
                        <x-ui.field label="Official Receipt Number" for="bp-package-receipt">
                            <x-ui.input id="bp-package-receipt" name="receipt_number" x-bind:disabled="!editing" maxlength="120" placeholder="Optional OR #" :value="$previous('receipt_number')" />
                        </x-ui.field>
                    </div>

                    <x-ui.file-dropzone
                        replaceable
                        id="bp-package-receipt-file"
                        name="receipt_file"
                        title="Upload Business Permit Receipt"
                        model="receiptFile"
                        x-show="editing || receiptFile"
                        accept=".pdf,.jpg,.jpeg,.png"
                        formats="PDF, PNG or JPEG up to 10 MB"
                        :full="false"
                        on-preview="previewPermitFile('bp-package-receipt-file', savedFiles.receipt?.url ? savedFiles.receipt.url + '?preview=1' : '', savedFiles.receipt?.url, 'Business Permit Receipt', receiptFile)"
                        on-change="if ($event.target.files.length) { receiptFile = $event.target.files[0].name; }"
                        on-remove="clearLocalPreview('bp-package-receipt-file'); receiptFile = savedFiles.receipt?.name || ''; const el = document.getElementById('bp-package-receipt-file'); if (el) el.value = '';"
                    />
                </div>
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
                    <span>Complete the Business Permit checklist to unlock CTC Business Permit fields.</span>
                </div>

                <div class="pl-permit-form" x-show="packageReady" x-transition.opacity.duration.200ms @if ($locked) x-cloak @endif>
                    <div id="bp-package-ctc" class="flex items-center gap-3" role="group" aria-labelledby="bp-ctc-question">
                        <span id="bp-ctc-question" class="text-sm font-semibold leading-snug text-[var(--ui-ink-strong)]">Is CTC Business Permit Secured?</span>
                        <input type="hidden" name="ctc_status" value="{{ $initialCtc }}" :value="ctc">
                        <div class="flex shrink-0 items-center gap-2">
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
                    </div>

                    <fieldset
                        class="pl-permit-ctc-fieldset min-w-0"
                        data-bp-ctc-upload
                        @disabled($ctcLocked)
                        x-bind:disabled="!packageReady || ctc !== 'obtained'"
                    >
                        <div x-show="editing || ctcFile" class="pl-lockable-dropzone" :class="{ 'is-locked': !packageReady || ctc !== 'obtained' }">
                            <x-ui.file-dropzone
                                replaceable
                                id="bp-package-ctc-file"
                                name="ctc_file"
                                title="Upload CTC Business Permit"
                                model="ctcFile"
                        x-show="editing || ctcFile"
                                accept=".pdf,.jpg,.jpeg,.png"
                                formats="PDF, PNG or JPEG up to 10 MB"
                                :full="false"
                                on-preview="previewPermitFile('bp-package-ctc-file', savedFiles.ctc?.url ? savedFiles.ctc.url + '?preview=1' : '', savedFiles.ctc?.url, 'Certified True Copy (CTC)', ctcFile)"
                                on-change="if ($event.target.files.length) { ctcFile = $event.target.files[0].name; }"
                                on-remove="clearLocalPreview('bp-package-ctc-file'); ctcFile = savedFiles.ctc?.name || ''; const el = document.getElementById('bp-package-ctc-file'); if (el) el.value = '';"
                            />
                            <div
                                class="pl-dropzone-lock-overlay"
                                x-show="ctc !== 'obtained'"
                                x-transition.opacity.duration.200ms
                                @if ($initialCtc === 'obtained') x-cloak @endif
                                aria-hidden="true"
                            >
                                <span class="dd-dropzone-icon"><x-icons.lock-keyhole width="20" height="20" /></span>
                                <span class="dd-dropzone-title">Upload locked</span>
                                <span class="dd-dropzone-sub">Select Yes to unlock the upload.</span>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </section>
        </div>

    </fieldset>

    <div class="pl-permit-actions-end pt-1" x-show="packageReady">
        @if ($issued)
            <x-ui.button type="button" variant="secondary" size="sm" class="min-w-28" x-show="!editing" @click="editing = true">Edit</x-ui.button>
        @endif
        <x-ui.button type="submit" variant="primary" size="sm" class="min-w-28" x-show="editing" x-cloak>{{ $issued ? 'Save Changes' : 'Save Business Permit' }}</x-ui.button>
    </div>
</form>
