@php
    $key = $item['key'];
    $printable = $key === 'signed-form';
    $allowsUpload = \App\Models\LtoDraftItem::allowsUpload($key);
    $inputs = $fields[$key] ?? [];
    $defaults = collect($inputs)->map(fn ($field, $name) => match ($name) {
        'date' => $autoDate,
        'business-name' => $dealership['legal_name'],
        'business-address' => $dealership['address'] ?? '',
        default => '',
    });
@endphp
<section class="pl-permit-subpart" aria-label="{{ $item['label'] }}"
    x-data="ltoItem(@js($key), @js($saved->get($key)), @js($defaults))">
    @if (count($section['items']) > 1)
        <div class="pl-permit-subpart-head">
            <h3 class="pl-permit-subpart-title">{{ $item['label'] }}</h3>
        </div>
    @endif
    <form class="pl-permit-form" method="post" enctype="multipart/form-data"
        action="{{ route('sales-support.applications.save', ['item' => $key, 'dealer' => $dealership['reference_code']]) }}" @submit.prevent="save($el)"
        @if ($sharedSave)
            data-shared-save-item
            @lto-save-document="$event.detail.push(save($el, false))"
            @change="groupMessage = ''"
        @endif
        :class="{ 'is-readonly': !editing }"
        @input="capitalizeField($event); dirty['{{ $key }}'] = true; notice = ''" :aria-busy="busy">
        @csrf
        @if ($inputs)
            <div class="pl-permit-grid-2">
                @foreach ($inputs as $name => [$label, $rule, $type])
                    @php($fieldId = $key.'-'.$name)
                    <x-ui.field :label="$label" :for="$fieldId" :required="str_starts_with($rule, 'required')"
                        :hint="$name === 'residential-address' ? 'Required for the printable affidavit.' : null"
                        :class="in_array($name, ['business-address', 'residential-address'], true) ? 'md:col-span-2' : ''">
                        <x-ui.input :id="$fieldId" :type="$type" name="fields[{{ $name }}]"
                            :required="str_starts_with($rule, 'required')" :placeholder="$label"
                            :data-uppercase-field="$printable && in_array($type, ['text', 'tel'], true) ? $name : null"
                            :maxlength="$name === 'residential-address' ? 300 : null"
                            x-model="values['{{ $name }}']" x-bind:disabled="!editing || busy" />
                    </x-ui.field>
                @endforeach
            </div>
        @endif
        <template x-for="file in saved['{{ $key }}']?.files ?? []" :key="file.url">
            <button type="button" class="dd-dropzone-file-row is-compact" :aria-label="'Preview ' + file.name"
                @click="$dispatch('company-document-preview', { title: @js($item['label']), file_name: file.name, preview_url: file.url + '&amp;preview=1', download_url: file.url })">
                <x-icons.eye width="15" height="15" aria-hidden="true" />
                <span class="dd-dropzone-filename" x-text="file.name"></span>
            </button>
        </template>
        @if ($printable)
            <input type="file" id="lto-signed-form" name="attachments[]" accept=".pdf,.jpg,.jpeg,.png" hidden
                @change="if ($el.files.length) { picked = $el.files[0].name; save($el.form) }" :disabled="busy">
        @elseif ($allowsUpload)
            <fieldset x-show="editing" :disabled="busy || !editing" class="min-w-0">
                <x-ui.file-dropzone id="lto-{{ $key }}" name="attachments[]" model="picked"
                    :title="'Upload '.$item['label']" :formats="$item['hint']"
                    :multiple="$key === 'showroom'" :accept="$id === 'photos' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png'"
                    class="permit-document-upload" :replaceable="true" :preview="false"
                    on-change="picked = Array.from($event.target.files, file => file.name).join(', '); dirty['{{ $key }}'] = true"
                    :on-remove="'clearAttachment('.($sharedSave ? 'true' : 'false').')'" />
            </fieldset>
        @endif
        <p role="alert" x-show="error" x-text="error" class="ui-field-error" x-cloak></p>
        <div class="pl-permit-actions-row">
            <div class="pl-permit-actions-end">
                <x-ui.button type="button" variant="secondary" size="sm" x-show="!editing"
                    @click="editing = true; notice = ''" x-cloak>
                    <x-icons.pencil width="13" height="13" /> Edit
                </x-ui.button>
                <x-ui.button type="button" variant="secondary" size="sm" x-show="editing && (saved['{{ $key }}'] || dirty['{{ $key }}'])"
                    x-bind:disabled="busy" @click="cancel($el.form)" x-cloak>Cancel</x-ui.button>
                @if ($printable)
                    <x-ui.button type="button" variant="secondary" size="sm" x-bind:disabled="busy"
                        :data-print-url="route('sales-support.applications.printable-form', ['dealer' => $dealership['reference_code']])"
                        @click="exportPrintable($el.form, $el.dataset.printUrl)">
                        <x-slot:icon><x-icons.printer width="14" height="14" /></x-slot:icon>
                        Export Printable PDF
                    </x-ui.button>
                    <x-ui.button type="button" variant="primary" size="sm" x-bind:disabled="busy"
                        @click="if ($el.form.reportValidity()) { const input = $el.form.querySelector('input[type=file]'); input.value = ''; input.click() }">
                        <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                        Upload Signed &amp; Notarized Form
                    </x-ui.button>
                @elseif (! $sharedSave)
                    <x-ui.button type="submit" variant="primary" size="sm" x-show="editing" x-bind:disabled="busy">
                        @if ($allowsUpload)
                            <x-icons.upload width="13" height="13" />
                        @endif
                        <span x-text="busy ? 'Saving…' : (saved['{{ $key }}'] ? 'Save Changes' : @js($allowsUpload ? 'Save & Upload' : 'Save'))"></span>
                    </x-ui.button>
                @endif
            </div>
        </div>
    </form>
</section>
