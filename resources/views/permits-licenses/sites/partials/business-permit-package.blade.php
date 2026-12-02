@php
    $packageErrors = $errors->getBag('recordBusinessPermit');
    $previous = fn ($key, $fallback = '') => $packageErrors->any() && is_scalar(old($key)) ? old($key) : $fallback;
    $validUntil = $previous('printed_expiry_date', now('Asia/Manila')->year.'-12-31');
@endphp

<form method="POST" enctype="multipart/form-data"
    action="{{ route('permits-licenses.sites.business-permits.record', $site) }}"
    class="mt-5 grid gap-4 border-t border-[var(--ui-divider)] pt-4 sm:grid-cols-2"
    x-data="{ validity: @js($validUntil), ctc: @js($previous('ctc_status', 'pending')) }">
    @csrf
    <h3 class="dd-part-title sm:col-span-2">Record issued Business Permit</h3>
    <x-ui.field label="Business Permit No." for="bp-package-number" required>
        <x-ui.input id="bp-package-number" name="issued_permit_number" maxlength="120" :value="$previous('issued_permit_number')" required />
    </x-ui.field>
    <x-ui.field label="Upload Business Permit" for="bp-package-file" required>
        <x-ui.file-input id="bp-package-file" name="permit_file" accept=".pdf,.jpg,.jpeg,.png" required />
    </x-ui.field>
    <x-ui.field label="Business Permit validity date" for="bp-package-validity" hint="Defaults to December 31 of the permit year.">
        <x-ui.input id="bp-package-validity" name="printed_expiry_date" type="date" :value="$validUntil" x-model="validity" />
        <label x-show="validity && validity !== validity.slice(0, 4) + '-12-31'" x-cloak class="mt-2 flex items-center gap-2 text-sm">
            <input name="expiry_override_confirmed" type="checkbox" value="1" @checked($previous('expiry_override_confirmed'))>
            I confirm this date matches the printed permit.
        </label>
    </x-ui.field>
    <x-ui.field label="Official receipt number" for="bp-package-receipt" hint="May be recorded later with its file.">
        <x-ui.input id="bp-package-receipt" name="receipt_number" maxlength="120" :value="$previous('receipt_number')" />
    </x-ui.field>
    <x-ui.field label="Upload receipt" for="bp-package-receipt-file">
        <x-ui.file-input id="bp-package-receipt-file" name="receipt_file" accept=".pdf,.jpg,.jpeg,.png" />
    </x-ui.field>
    <x-ui.field label="Certified true copy (CTC) secured?" for="bp-package-ctc" required>
        <x-ui.select id="bp-package-ctc" name="ctc_status" x-model="ctc" required>
            <option value="pending" @selected($previous('ctc_status', 'pending') === 'pending')>No</option>
            <option value="obtained" @selected($previous('ctc_status') === 'obtained')>Yes</option>
        </x-ui.select>
    </x-ui.field>
    <div x-show="ctc === 'obtained'" x-cloak>
        <x-ui.field label="Upload certified true copy" for="bp-package-ctc-file" required>
            <x-ui.file-input id="bp-package-ctc-file" name="ctc_file" accept=".pdf,.jpg,.jpeg,.png"
                x-bind:required="ctc === 'obtained'" x-bind:disabled="ctc !== 'obtained'" />
        </x-ui.field>
    </div>
    <div class="sm:col-span-2">
        <x-ui.button type="submit" variant="primary">Save Business Permit</x-ui.button>
    </div>
</form>
