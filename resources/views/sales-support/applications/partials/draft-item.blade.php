@php
    $key = $item['key'];
    $inputs = $fields[$key] ?? [];
    $defaults = collect($inputs)->map(fn ($field, $name) => $name === 'date' ? $autoDate : '');
@endphp
<section class="pl-permit-subpart" aria-label="{{ $item['label'] }}"
    x-data="ltoItem(@js($key), @js($saved->get($key)), @js($defaults))">
    @if (count($section['items']) > 1)
        <div class="pl-permit-subpart-head">
            <h3 class="pl-permit-subpart-title">{{ $item['label'] }}</h3>
        </div>
    @endif
    <form class="pl-permit-form" method="post" enctype="multipart/form-data"
        action="{{ route('sales-support.applications.save', $key) }}" @submit.prevent="save($el)"
        @if ($sharedSave)
            data-shared-save-item
            @lto-save-document="$event.detail.push(save($el, false))"
            @change="groupMessage = ''"
        @endif
        :class="{ 'is-readonly': !editing }"
        @input="dirty['{{ $key }}'] = true; notice = ''" :aria-busy="busy">
        @csrf
        @if ($inputs)
            <div class="pl-permit-grid-2">
                @foreach ($inputs as $name => [$label, $rule, $type])
                    @php($fieldId = $key.'-'.$name)
                    <x-ui.field :label="$label" :for="$fieldId" :required="str_starts_with($rule, 'required')"
                        :class="$name === 'business-address' ? 'md:col-span-2' : ''">
                        <x-ui.input :id="$fieldId" :type="$type" name="fields[{{ $name }}]"
                            :required="str_starts_with($rule, 'required')" :placeholder="$label"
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
        <fieldset x-show="editing" :disabled="busy || !editing" class="min-w-0">
            <x-ui.file-dropzone id="lto-{{ $key }}" name="attachments[]" model="picked"
                :title="'Upload '.$item['label']" :formats="$item['hint']"
                :multiple="$key === 'showroom'" :accept="$id === 'photos' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png'"
                class="permit-document-upload" :replaceable="true" :preview="false"
                on-change="picked = Array.from($event.target.files, file => file.name).join(', '); dirty['{{ $key }}'] = true"
                :on-remove="'clearAttachment('.($sharedSave ? 'true' : 'false').')'" />
        </fieldset>
        <p role="alert" x-show="error" x-text="error" class="ui-field-error" x-cloak></p>
        <div class="pl-permit-actions-row">
            <div class="pl-permit-actions-end">
                <x-ui.button type="button" variant="secondary" size="sm" x-show="!editing"
                    @click="editing = true; notice = ''" x-cloak>
                    <x-icons.pencil width="13" height="13" /> Edit
                </x-ui.button>
                <x-ui.button type="button" variant="secondary" size="sm" x-show="editing && (saved['{{ $key }}'] || dirty['{{ $key }}'])"
                    x-bind:disabled="busy" @click="cancel($el.form)" x-cloak>Cancel</x-ui.button>
                @unless ($sharedSave)
                    <x-ui.button type="submit" variant="primary" size="sm" x-show="editing" x-bind:disabled="busy">
                        <x-icons.upload width="13" height="13" />
                        <span x-text="busy ? 'Saving…' : (saved['{{ $key }}'] ? 'Save Changes' : 'Save &amp; Upload')"></span>
                    </x-ui.button>
                @endunless
            </div>
        </div>
    </form>
</section>
