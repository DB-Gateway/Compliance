@php
    $key = $item['key'];
    $representativePresetsUrl = route('sales-support.representative-presets.index');
    $isRenewal = $isRenewal ?? false;
    $isSignedForm = in_array($key, ['signed-form', 'renewal-signed-form'], true);
    $closedRenewal = ($isRenewal && $completedRenewal) || ($dealerClosed ?? false);
    $printable = $key === 'signed-form';
    $allowsUpload = \App\Models\LtoDraftItem::allowsUpload($key);
    $hasItemHeading = count($section['items']) > 1 && ! in_array($id, ['documents-ids', 'secretary-certificate', 'photos'], true);
    $editing = $isSignedForm ? 'editing' : "panelEditing('{$id}')";
    $locked = ($dealerClosed ?? false) ? 'true' : ($isSignedForm ? '!editing || busy' : "panelLocked('{$id}')");
    $inputs = $fields[$key] ?? [];
    $inputs = match ($key) {
        'confirmation' => Illuminate\Support\Arr::except($inputs, ['created-date']),
        'renewal-signed-form' => Illuminate\Support\Arr::except($inputs, ['prior-accreditation-number', 'prior-expiry-date', 'date']),
        default => $inputs,
    };
    $defaults = collect($inputs)->map(fn ($field, $name) => match ($name) {
        'date' => $autoDate,
        'business-name' => $dealership['legal_name'],
        'business-address' => $dealership['address'] ?? '',
        default => '',
    });
    $saveAction = $isRenewal
        ? route('sales-support.renewals.save', [$accreditation, $key, 'cycle' => $renewalCycle])
        : route('sales-support.applications.save', ['item' => $key, 'dealer' => $dealership['reference_code']]);
@endphp
<section @class(['pl-permit-subpart' => ! $usesDndDocumentStyle, 'dd-part dd-part-flat dd-document-entry' => $usesDndDocumentStyle])
    @if ($usesDndDocumentStyle && $hasItemHeading) aria-labelledby="lto-{{ $key }}-heading" @else aria-label="{{ $item['label'] }}" @endif
    x-data="ltoItem(@js($key), @js($saved->get($key)), @js($defaults), @js($representativePresetsUrl))">
    @if ($usesDndDocumentStyle && $hasItemHeading)
        <div class="dd-part-head">
            <h3 class="dd-part-title" id="lto-{{ $key }}-heading">{{ $item['label'] }}</h3>
        </div>
    @elseif ($hasItemHeading)
        <div class="pl-permit-subpart-head">
            <h3 class="pl-permit-subpart-title">{{ $item['label'] }}</h3>
        </div>
    @endif
    <form class="pl-permit-form" method="post" enctype="multipart/form-data"
        action="{{ $saveAction }}"
        @if ($isSignedForm)
            @submit.prevent
        @else
            data-lto-item="{{ $key }}"
            @submit.prevent="savePanel('{{ $id }}')"
            @lto-save-document="$event.detail.push(save($el, false))"
        @endif
        :class="{ 'is-readonly': !({{ $editing }}) }"
        @invalid.capture="showValidationToast($event)"
        @input="trackFieldInput($event)" :aria-busy="busy">
        @csrf
        @if ($inputs)
            <div class="pl-permit-grid-2">
                @foreach ($inputs as $name => [$label, $rule, $type])
                    @php
                        $fieldId = $key.'-'.$name;
                        $lockedFromDnd = $isSignedForm && in_array($name, ['business-name', 'business-address'], true);
                        $fieldHint = match (true) {
                            in_array($fieldId, ['renewal-signed-form-business-address', 'signed-form-business-name'], true) => null,
                            $isSignedForm && $name === 'residential-address' => 'Required for the printable affidavit.',
                            $lockedFromDnd => 'Auto-filled from DND.',
                            default => null,
                        };
                    @endphp
                    @if ($key === 'signed-form' && $name === 'representative')
                        <div class="ui-field">
                            <div class="dd-field-label-row">
                                <label class="ui-field-label" for="{{ $fieldId }}">Authorized Representative <span class="ui-field-required" aria-hidden="true">*</span></label>
                                <button type="button" class="dd-inline-action-link" data-dialog-open="ltoRepresentativePresetDialog" aria-controls="ltoRepresentativePresetDialog" aria-haspopup="dialog" :disabled="{{ $locked }}">+ Add</button>
                            </div>
                            <select id="{{ $fieldId }}" class="ui-select" name="fields[representative]" required :disabled="{{ $locked }}" x-model="values.representative" @change="selectRepresentative($event.target.value)">
                                <option value="">Select representative</option>
                                <option x-show="values.representative && !representativePresets.some(p => p.representative === values.representative)" :value="values.representative" x-text="values.representative"></option>
                                <template x-for="preset in representativePresets" :key="preset.id"><option :value="preset.representative" x-text="preset.representative"></option></template>
                            </select>
                        </div>
                    @else
                    <x-ui.field :label="$label" :for="$fieldId" :required="str_starts_with($rule, 'required')"
                        :hint="$fieldHint"
                        :class="$key === 'confirmation' || in_array($name, ['business-address', 'residential-address'], true) ? 'md:col-span-2' : ''">
                        <x-ui.input :id="$fieldId" :type="$type" name="fields[{{ $name }}]"
                            :required="str_starts_with($rule, 'required')" :placeholder="$label"
                            :readonly="$lockedFromDnd"
                            :data-uppercase-field="$isSignedForm && ! $lockedFromDnd && in_array($type, ['text', 'tel'], true) ? $name : null"
                            :maxlength="$name === 'residential-address' ? 300 : null"
                            x-model="values['{{ $name }}']" x-bind:disabled="{{ $locked }}" />
                    </x-ui.field>
                    @endif
                @endforeach
            </div>
        @endif
        @if ($allowsUpload && ! $isSignedForm)
            <x-ui.file-dropzone id="lto-{{ $key }}" name="attachments[]" model="attachmentName"
                :title="'Upload '.$item['label']" :formats="$item['hint']"
                :upload-label="$item['label']"
                :multiple="$key === 'showroom'" :accept="$id === 'photos' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png'"
                :class="$usesDndDocumentStyle ? 'dd-dealer-document-upload' : 'permit-document-upload'"
                :replaceable="true" :locked-when="$locked"
                document-style view-action download-icon-only
                :document-uploaded-expression="$key === 'showroom' ? 'uploadTime(row)' : 'uploadTime(attachmentRows[0])'"
                :download-url="$usesDndDocumentStyle ? $locked.' && '.($key === 'showroom' ? 'row.url' : 'attachmentRows[0]?.url') : null"
                :rows="$key === 'showroom' ? 'attachmentRows' : null" file-error="error"
                on-change="selectAttachment($event.target)"
                :on-preview="'previewAttachment('.Illuminate\Support\Js::from($item['label']).($key === 'showroom' ? ', row)' : ')')"
                :on-remove="$key === 'showroom' ? 'removeAttachment(row)' : 'removeAttachment()'">
                @if ($usesDndDocumentStyle)
                    <x-slot:icon>
                        @if (in_array($key, ['corporate_secretary_ids', 'authorized_signatory_ids', 'showroom', 'lto_tarpaulin', 'glass_door', 'facade'], true))
                            <x-icons.camera width="20" height="20" />
                        @else
                            <span x-show="!attachmentName"><x-icons.file-text width="20" height="20" /></span>
                            <span x-show="attachmentName" x-cloak><x-icons.file-check width="20" height="20" /></span>
                        @endif
                    </x-slot:icon>
                @endif
            </x-ui.file-dropzone>
        @elseif (! $isSignedForm)
            <p class="ui-field-error" role="alert" x-show="error" x-text="error" x-cloak></p>
        @endif
        @if ($allowsUpload && ! $closedRenewal)
            <p class="ui-field-hint" x-show="saved['{{ $key }}']?.missing_files" x-cloak>
                A previously uploaded file is unavailable. Upload a replacement.
            </p>
        @endif
        @if ($isSignedForm)
            <template x-for="file in saved['{{ $key }}']?.files ?? []" :key="file.url">
                <div class="ui-field ui-field-full dd-replaceable-upload">
                    <div class="dd-dropzone-file-row is-compact dd-attached-file dd-document-style lto-signed-file">
                        <button type="button" class="dd-dropzone-file-trigger"
                            :aria-label="'Preview ' + file.name"
                            @click="previewAttachment(@js($item['label']), file)">
                            <span class="dd-dropzone-icon" aria-hidden="true">
                                <x-icons.file-check width="20" height="20" />
                            </span>
                            <span class="dd-dropzone-title">{{ $item['label'] }}</span>
                            <span class="dd-dropzone-sub" x-text="uploadTime(file)"></span>
                        </button>
                        <button type="button" class="dd-inline-action-link dd-document-view-action" aria-label="View {{ $item['label'] }}" title="View" @click="previewAttachment(@js($item['label']), file)"><x-icons.eye width="20" height="20" /></button>
                        <a class="dd-inline-action-link" :href="file.url" :download="file.name" aria-label="Download {{ $item['label'] }}" title="Download"><x-icons.download width="20" height="20" /></a>
                        <button type="button" class="dd-inline-action-link" aria-label="Replace {{ $item['label'] }}"
                            x-show="editing && !busy" x-cloak
                            data-dialog-open="ltoSignedFormDialog" aria-controls="ltoSignedFormDialog" aria-haspopup="dialog">
                            <x-icons.refresh-cw width="20" height="20" />
                        </button>
                        @if ($printable)
                            <button type="button" class="dd-dropzone-remove" aria-label="Remove file for {{ $item['label'] }}"
                                x-show="editing && !busy" x-cloak
                                @click="removeSignedFormFile($el.closest('form'))">
                                <x-icons.trash-2 width="20" height="20" />
                            </button>
                        @endif
                    </div>
                </div>
            </template>
            @unless ($closedRenewal)
            <div class="pl-permit-actions-row">
                <div class="pl-permit-actions-end">
                    <x-ui.button type="button" variant="secondary" size="sm" x-show="hasSignedFile && !editing"
                        @click="editing = true" x-cloak>
                        <x-icons.pencil width="13" height="13" /> Edit
                    </x-ui.button>
                    <x-ui.button type="button" variant="secondary" size="sm" x-show="hasSignedFile && editing"
                        @click="editing = false" x-bind:disabled="busy" x-cloak>
                        Done
                    </x-ui.button>
                        <x-ui.button type="button" variant="secondary" size="sm" x-show="!hasSignedFile" x-bind:disabled="busy"
                            :data-print-url="$isRenewal
                                ? route('sales-support.renewals.printable-form', ['accreditation' => $accreditation, 'cycle' => $renewalCycle])
                                : route('sales-support.applications.printable-form', ['dealer' => $dealership['reference_code']])"
                            @click="exportPrintable($el.form, $el.dataset.printUrl)">
                            <x-slot:icon><x-icons.printer width="14" height="14" /></x-slot:icon>
                            Export Printable PDF
                        </x-ui.button>
                    <x-ui.button type="button" variant="primary" size="sm" x-show="!hasSignedFile" x-bind:disabled="busy"
                        data-dialog-open="ltoSignedFormDialog" aria-controls="ltoSignedFormDialog" aria-haspopup="dialog">
                        <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                        Upload Signed &amp; Notarized Form
                    </x-ui.button>
                </div>
            </div>
            @endunless
        @endif
    </form>
    @if ($key === 'signed-form')
        <x-ui.dialog id="ltoRepresentativePresetDialog" title="Add representative preset" size="md">
            <form id="lto-representative-preset-form" class="grid gap-4" @submit.prevent="saveRepresentativePreset($el)">
                <x-ui.field label="Authorized Representative" for="lto-preset-representative" required><x-ui.input id="lto-preset-representative" name="representative" required maxlength="255" /></x-ui.field>
                <x-ui.field label="Designation" for="lto-preset-designation" required><x-ui.input id="lto-preset-designation" name="designation" required maxlength="255" /></x-ui.field>
                <x-ui.field label="Residential Address" for="lto-preset-address" required><x-ui.input id="lto-preset-address" name="residential_address" required maxlength="300" /></x-ui.field>
                <p class="ui-field-error" x-show="presetError" x-text="presetError" role="alert" x-cloak></p>
            </form>
            <x-slot:footer><x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button><x-ui.button type="submit" form="lto-representative-preset-form" x-bind:disabled="presetSaving">Save preset</x-ui.button></x-slot:footer>
        </x-ui.dialog>
    @endif
    @if ($isSignedForm && ! $closedRenewal)
        <x-ui.dialog id="ltoSignedFormDialog" title="Upload Signed & Notarized Form" size="lg" :dismissible="false"
            :description="$isRenewal ? 'Upload the signed and notarized copy of the LTO renewal form.' : 'Upload the signed and notarized copy of the LTO application form.'"
            @cancel="if (busy) $event.preventDefault()"
            @close="if (!busy) { $refs.signedUpload.reset(); clearAttachment(); notarizedConfirmed = false; resetMismatch(); signedUploadToast = null }">
            @include('sales-support.applications.partials.feedback-toast', ['toastSource' => 'signedUploadToast'])
            <form id="lto-signed-upload" x-ref="signedUpload" class="grid gap-4" method="post" enctype="multipart/form-data"
                action="{{ $saveAction }}"
                @submit.prevent="save($el)" @invalid.capture="showValidationToast($event, true)" :aria-busy="busy">
                @csrf
                <fieldset :disabled="busy" class="min-w-0">
                    <x-ui.file-dropzone id="lto-{{ $key }}" name="attachments[]" model="picked"
                        title="Upload Signed & Notarized Form" :formats="$item['hint']"
                        accept=".pdf,.jpg,.jpeg,.png" class="[&_.dd-dropzone]:min-h-40 [&_.dd-dropzone]:py-8"
                        :replaceable="true" :required="true" file-error="error" document-style view-action
                        document-uploaded-expression="uploadTime(attachmentRows[0])"
                        :on-preview="'previewAttachment('.Illuminate\Support\Js::from($item['label']).')'"
                        on-change="selectAttachment($event.target)"
                        on-remove="clearAttachment()">
                        <x-slot:icon><span x-show="!picked"><x-icons.file-text width="20" height="20" /></span><span x-show="picked" x-cloak><x-icons.file-check width="20" height="20" /></span></x-slot:icon>
                    </x-ui.file-dropzone>
                </fieldset>
                <label for="lto-signed-and-notarized"
                    class="flex cursor-pointer items-center gap-3 rounded-lg border px-4 py-3 transition-colors"
                    :class="notarizedConfirmed
                        ? 'border-[var(--ui-status-done)] bg-[var(--ui-status-done-bg)]'
                        : 'border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] hover:border-[var(--ui-border-strong)]'">
                    <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                        <input type="checkbox" id="lto-signed-and-notarized" name="signed_and_notarized" value="1"
                            x-model="notarizedConfirmed" required :disabled="busy"
                            class="peer h-5 w-5 cursor-pointer appearance-none rounded-md border border-[var(--ui-border-strong)] bg-[var(--ui-surface)] transition-colors checked:border-[var(--ui-status-done)] checked:bg-[var(--ui-status-done)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)] disabled:cursor-not-allowed disabled:opacity-60">
                        <x-icons.check width="13" height="13"
                            class="pointer-events-none absolute text-white opacity-0 transition-opacity peer-checked:opacity-100" />
                    </span>
                    <span class="text-sm font-medium text-[var(--ui-ink)]">
                        I confirm that this document is signed and notarized.
                        <span class="ui-field-required" aria-hidden="true">*</span>
                    </span>
                </label>
                    <div x-show="hasMismatch" x-cloak class="grid gap-3 rounded-lg border border-[var(--ui-status-danger)] bg-[var(--ui-status-danger-bg)] p-3.5 text-sm">
                        <div class="flex items-start gap-2 text-[var(--ui-status-danger)]">
                            <x-icons.triangle-alert width="16" height="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                            <div class="grid gap-1">
                                <p class="font-semibold">Document fields mismatched or could not be verified</p>
                                <ul class="list-disc pl-4 text-xs">
                                    <template x-for="reason in mismatchReasons" :key="reason">
                                        <li x-text="reason"></li>
                                    </template>
                                </ul>
                            </div>
                        </div>
                        <label for="lto-manual-override"
                            class="flex cursor-pointer items-center gap-3 rounded-lg border px-3.5 py-2.5 transition-colors"
                            :class="manualOverride
                                ? 'border-[var(--ui-status-done)] bg-[var(--ui-status-done-bg)]'
                                : 'border-[var(--ui-divider)] bg-[var(--ui-surface)] hover:border-[var(--ui-border-strong)]'">
                            <span class="relative flex h-5 w-5 shrink-0 items-center justify-center">
                                <input type="checkbox" id="lto-manual-override" name="manual_override" value="1"
                                    x-model="manualOverride" :required="hasMismatch" :disabled="busy"
                                    class="peer h-5 w-5 cursor-pointer appearance-none rounded-md border border-[var(--ui-border-strong)] bg-[var(--ui-surface)] transition-colors checked:border-[var(--ui-status-done)] checked:bg-[var(--ui-status-done)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)] disabled:cursor-not-allowed disabled:opacity-60">
                                <x-icons.check width="13" height="13"
                                    class="pointer-events-none absolute text-white opacity-0 transition-opacity peer-checked:opacity-100" />
                            </span>
                            <span class="text-sm font-medium text-[var(--ui-ink)]">
                                I have manually checked this document and approve uploading it anyway.
                                <span class="ui-field-required" aria-hidden="true">*</span>
                            </span>
                        </label>
                    </div>
            </form>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" size="sm" data-dialog-close x-bind:disabled="busy">Cancel</x-ui.button>
                <x-ui.button type="submit" form="lto-signed-upload" variant="primary" size="sm" x-bind:disabled="busy">
                    <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                    <span x-text="busy ? 'Uploading…' : 'Upload Document'">Upload Document</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif
</section>
