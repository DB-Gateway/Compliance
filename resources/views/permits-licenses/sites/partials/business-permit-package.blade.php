@php
    $packageErrors = $errors->getBag('recordBusinessPermit');
    $previous = fn ($key, $fallback = '') => $packageErrors->any() && is_scalar(old($key)) ? old($key) : $fallback;
    $validUntil = $previous('printed_expiry_date', now('Asia/Manila')->year.'-12-31');
@endphp

<form method="POST" enctype="multipart/form-data"
    action="{{ route('permits-licenses.sites.business-permits.record', $site) }}"
    class="pl-permit-form mt-3 border-t border-[var(--ui-divider)] pt-3"
    x-data="{
        validity: @js($validUntil),
        ctc: @js($previous('ctc_status', 'pending')),
        permitFile: '',
        receiptFile: '',
        ctcFile: '',
    }">
    @csrf
    <h3 class="pl-permit-subpart-title">Record issued Business Permit</h3>

    <div class="pl-permit-grid-3">
        <x-ui.field label="Business Permit No." for="bp-package-number" required>
            <x-ui.input id="bp-package-number" name="issued_permit_number" maxlength="120" placeholder="e.g. BP-2026-00412" :value="$previous('issued_permit_number')" required />
        </x-ui.field>

        <x-ui.field label="Business Permit validity date" for="bp-package-validity">
            <x-ui.input id="bp-package-validity" name="printed_expiry_date" type="date" :value="$validUntil" x-model="validity" />
            <label x-show="validity && validity !== validity.slice(0, 4) + '-12-31'" x-cloak class="mt-1.5 flex items-center gap-2 text-xs">
                <input name="expiry_override_confirmed" type="checkbox" value="1" @checked($previous('expiry_override_confirmed'))>
                I confirm this date matches the printed permit.
            </label>
        </x-ui.field>

        <x-ui.field label="Official receipt number" for="bp-package-receipt">
            <x-ui.input id="bp-package-receipt" name="receipt_number" maxlength="120" placeholder="Optional OR #" :value="$previous('receipt_number')" />
        </x-ui.field>
    </div>

    <div class="pl-permit-grid-2">
        <x-ui.file-dropzone
            replaceable
            id="bp-package-file"
            name="permit_file"
            required
            title="Upload Business Permit"
            model="permitFile"
            accept=".pdf,.jpg,.jpeg,.png"
            formats="PDF, PNG or JPEG up to 10 MB"
            :full="false"
            on-preview="previewPermitFile('bp-package-file', '', '', 'Business Permit', permitFile)"
            on-change="if ($event.target.files.length) { permitFile = $event.target.files[0].name; }"
            on-remove="clearLocalPreview('bp-package-file'); permitFile = ''; const el = document.getElementById('bp-package-file'); if (el) el.value = '';"
        />

        <x-ui.file-dropzone
            replaceable
            id="bp-package-receipt-file"
            name="receipt_file"
            title="Upload Receipt"
            model="receiptFile"
            accept=".pdf,.jpg,.jpeg,.png"
            formats="PDF, PNG or JPEG up to 10 MB"
            :full="false"
            on-preview="previewPermitFile('bp-package-receipt-file', '', '', 'Official Receipt', receiptFile)"
            on-change="if ($event.target.files.length) { receiptFile = $event.target.files[0].name; }"
            on-remove="clearLocalPreview('bp-package-receipt-file'); receiptFile = ''; const el = document.getElementById('bp-package-receipt-file'); if (el) el.value = '';"
        />
    </div>

    <div class="pl-permit-grid-2 items-end">
        <x-ui.field label="Certified true copy (CTC) secured?" for="bp-package-ctc" required>
            <x-ui.select id="bp-package-ctc" name="ctc_status" x-model="ctc" required>
                <option value="pending" @selected($previous('ctc_status', 'pending') === 'pending')>No</option>
                <option value="obtained" @selected($previous('ctc_status') === 'obtained')>Yes</option>
            </x-ui.select>
        </x-ui.field>

        <div x-show="ctc === 'obtained'" x-cloak>
            <x-ui.file-dropzone
                replaceable
                id="bp-package-ctc-file"
                name="ctc_file"
                title="Upload Certified True Copy"
                model="ctcFile"
                accept=".pdf,.jpg,.jpeg,.png"
                formats="PDF, PNG or JPEG up to 10 MB"
                :full="false"
                on-preview="previewPermitFile('bp-package-ctc-file', '', '', 'Certified True Copy (CTC)', ctcFile)"
                on-change="if ($event.target.files.length) { ctcFile = $event.target.files[0].name; }"
                on-remove="clearLocalPreview('bp-package-ctc-file'); ctcFile = ''; const el = document.getElementById('bp-package-ctc-file'); if (el) el.value = '';"
            />
        </div>
    </div>

    <div class="pl-permit-actions-end pt-1">
        <x-ui.button type="submit" variant="primary" size="sm">Save Business Permit</x-ui.button>
    </div>
</form>
