@php
    $key = $item['key'];
    $isRenewal = $isRenewal ?? false;
    $isSignedForm = in_array($key, ['signed-form', 'renewal-signed-form'], true);
    $closedRenewal = $isRenewal && $completedRenewal;
    $printable = $key === 'signed-form';
    $allowsUpload = \App\Models\LtoDraftItem::allowsUpload($key);
    $hasItemHeading = count($section['items']) > 1;
    $editing = $isSignedForm ? 'editing' : "panelEditing('{$id}')";
    $locked = $isSignedForm ? '!editing || busy' : "panelLocked('{$id}')";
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
    x-data="ltoItem(@js($key), @js($saved->get($key)), @js($defaults))">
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
                    <x-ui.field :label="$label" :for="$fieldId" :required="str_starts_with($rule, 'required')"
                        :hint="$fieldHint"
                        :class="in_array($name, ['business-address', 'residential-address'], true) ? 'md:col-span-2' : ''">
                        <x-ui.input :id="$fieldId" :type="$type" name="fields[{{ $name }}]"
                            :required="str_starts_with($rule, 'required')" :placeholder="$label"
                            :readonly="$lockedFromDnd"
                            :data-uppercase-field="$isSignedForm && ! $lockedFromDnd && in_array($type, ['text', 'tel'], true) ? $name : null"
                            :maxlength="$name === 'residential-address' ? 300 : null"
                            x-model="values['{{ $name }}']" x-bind:disabled="{{ $locked }}" />
                    </x-ui.field>
                @endforeach
            </div>
        @endif
        @if ($allowsUpload && ! $isSignedForm)
            <x-ui.file-dropzone id="lto-{{ $key }}" name="attachments[]" model="attachmentName"
                :title="'Upload '.$item['label']" :formats="$item['hint']"
                :upload-label="$usesDndDocumentStyle ? 'Upload File' : null"
                :multiple="$key === 'showroom'" :accept="$id === 'photos' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png'"
                :class="$usesDndDocumentStyle ? 'dd-dealer-document-upload' : 'permit-document-upload'"
                :replaceable="true" :locked-when="$locked"
                :download-url="$usesDndDocumentStyle ? $locked.' && '.($key === 'showroom' ? 'row.url' : 'attachmentRows[0]?.url') : null"
                :rows="$key === 'showroom' ? 'attachmentRows' : null" file-error="error"
                on-change="selectAttachment($event.target)"
                :on-preview="'previewAttachment('.Illuminate\Support\Js::from($item['label']).($key === 'showroom' ? ', row)' : ')')"
                :on-remove="$key === 'showroom' ? 'removeAttachment(row)' : 'removeAttachment()'">
                @if ($usesDndDocumentStyle)
                    <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>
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
                    <div class="dd-dropzone-file-row is-compact dd-attached-file">
                        <button type="button" class="dd-dropzone-file-trigger"
                            :aria-label="'Preview ' + file.name"
                            @click="previewAttachment(@js($item['label']), file)">
                            <span class="dd-dropzone-icon" aria-hidden="true">
                                <x-icons.paperclip width="20" height="20" />
                            </span>
                            <span class="dd-dropzone-title">{{ $item['label'] }}</span>
                            <span class="dd-dropzone-sub dd-dropzone-filename" x-text="file.name" :title="file.name"></span>
                        </button>
                        <button type="button" class="dd-inline-action-link" aria-label="Replace {{ $item['label'] }}"
                            x-show="editing && !busy" x-cloak
                            data-dialog-open="ltoSignedFormDialog" aria-controls="ltoSignedFormDialog" aria-haspopup="dialog">
                            <x-icons.upload width="16" height="16" />
                            Replace
                        </button>
                        @if ($printable)
                            <button type="button" class="dd-dropzone-remove" aria-label="Remove file for {{ $item['label'] }}"
                                x-show="editing && !busy" x-cloak
                                @click="removeSignedFormFile($el.closest('form'))">
                                <x-icons.x width="16" height="16" />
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
                        :replaceable="true" :required="true" file-error="error"
                        :on-preview="'previewAttachment('.Illuminate\Support\Js::from($item['label']).')'"
                        on-change="selectAttachment($event.target)"
                        on-remove="clearAttachment()" />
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
