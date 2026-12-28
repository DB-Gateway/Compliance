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
    x-data="ltoItem(@js($key), @js($saved->get($key)), @js($defaults), @js($representativePresetsUrl), @js($directoryRepresentativePresets ?? []))">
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
                        $isPresetField = $isSignedForm && in_array($name, ['representative', 'designation', 'residential-address'], true);
                        $fieldLocked = ($dealerClosed ?? false) ? 'true' : ($isPresetField ? 'hasSignedFile || !editing || busy' : $locked);
                        $fieldHint = match (true) {
                            in_array($fieldId, ['renewal-signed-form-business-address', 'signed-form-business-name'], true) => null,
                            $isSignedForm && $name === 'residential-address' => 'Required for the printable affidavit.',
                            $lockedFromDnd => 'Auto-filled from DND.',
                            default => null,
                        };
                    @endphp
                    @if ($isSignedForm && $name === 'representative')
                        <div class="ui-field">
                            <div class="dd-field-label-row items-center">
                                <label class="ui-field-label" for="{{ $fieldId }}">
                                    <span>Authorized Representative</span>
                                    <span class="ui-field-required" aria-hidden="true">*</span>
                                </label>
                                @unless ($closedRenewal)
                                    <div class="flex shrink-0 items-center" x-show="!hasSignedFile && editing" x-cloak>
                                        <button type="button" class="dd-manage-trigger"
                                            aria-label="Manage authorized representatives"
                                            aria-haspopup="dialog"
                                            aria-controls="ltoRepresentativePresetDialog"
                                            :disabled="{{ $fieldLocked }}"
                                            @click="openRepresentativePresetDialog()">
                                            <x-icons.settings width="12" height="12" aria-hidden="true" />
                                            <span>Manage</span>
                                        </button>
                                    </div>
                                @endunless
                            </div>
                            <select id="{{ $fieldId }}" class="ui-select" name="fields[representative]" required :disabled="{{ $fieldLocked }}" x-model="values.representative" @change="selectRepresentative($event.target.value)">
                                <option value="">Select representative</option>
                                <template x-if="values.representative && !representativePresets.some(p => p.representative === values.representative)">
                                    <option :value="values.representative" x-text="values.representative"></option>
                                </template>
                                <template x-for="preset in representativePresets" :key="preset.id">
                                    <option :value="preset.representative" x-text="preset.representative"></option>
                                </template>
                            </select>
                        </div>
                    @else
                    <x-ui.field :label="$label" :for="$fieldId" :required="str_starts_with($rule, 'required')"
                        :hint="$fieldHint"
                        :class="$key === 'confirmation' || in_array($name, ['business-address', 'residential-address'], true) || ($isRenewal && $isSignedForm && $name === 'business-name') ? 'md:col-span-2' : ''">
                        <x-ui.input :id="$fieldId" :type="$type" name="fields[{{ $name }}]"
                            :required="str_starts_with($rule, 'required')" :placeholder="$label"
                            :readonly="$lockedFromDnd"
                            :data-uppercase-field="$isSignedForm && ! $lockedFromDnd && in_array($type, ['text', 'tel'], true) ? $name : null"
                            :maxlength="$name === 'residential-address' ? 300 : null"
                            x-model="values['{{ $name }}']" x-bind:disabled="{{ $fieldLocked }}" />
                    </x-ui.field>
                    @endif
                @endforeach
            </div>
        @endif
        @if ($allowsUpload && ! $isSignedForm)
            @php($isMultiUpload = in_array($key, ['showroom', 'authorized_signatory_ids', 'corporate_secretary_ids'], true))
            <div @if ($key === 'secretary_certificate' && ! $closedRenewal) @click.capture="interceptSecretaryPicker($event, {{ $locked }})" @endif>
            <x-ui.file-dropzone id="lto-{{ $key }}" name="attachments[]" model="attachmentName"
                :title="'Upload '.$item['label']" :formats="$item['hint']"
                :upload-label="$item['label']"
                :multiple="$isMultiUpload" :accept="$id === 'photos' ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png'"
                :class="$usesDndDocumentStyle ? 'dd-dealer-document-upload' : 'permit-document-upload'"
                :replaceable="true" :locked-when="$locked"
                document-style view-action download-icon-only
                :document-uploaded-expression="$isMultiUpload ? 'uploadTime(row)' : 'uploadTime(attachmentRows[0])'"
                :download-url="$usesDndDocumentStyle ? $locked.' && '.($isMultiUpload ? 'row.url' : 'attachmentRows[0]?.url') : null"
                :rows="$isMultiUpload ? 'attachmentRows' : null" file-error="error"
                on-change="selectAttachment($event.target)"
                :on-preview="'previewAttachment('.Illuminate\Support\Js::from($item['label']).($isMultiUpload ? ', row)' : ')')"
                :on-remove="$isMultiUpload ? 'removeAttachment(row)' : 'removeAttachment()'">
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
            </div>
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
                        @unless ($closedRenewal)
                            <button type="button" class="dd-inline-action-link" aria-label="Replace {{ $item['label'] }}" title="Replace"
                                x-show="editing && !busy" x-cloak
                                data-dialog-open="ltoSignedFormDialog" aria-controls="ltoSignedFormDialog" aria-haspopup="dialog">
                                <x-icons.refresh-cw width="20" height="20" />
                            </button>
                            <button type="button" class="dd-dropzone-remove" aria-label="Remove file for {{ $item['label'] }}" title="Remove"
                                x-show="editing && !busy" x-cloak
                                @click="requestRemoveSignedForm($el.closest('form'))">
                                <x-icons.trash-2 width="20" height="20" />
                            </button>
                        @endunless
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
        @include('sales-support.applications.partials.representative-preset-dialog')
    @endif
    @if ($isSignedForm && ! $closedRenewal)
        <x-ui.dialog
            id="ltoRemoveSignedFormDialog"
            x-ref="removeSignedFormDialog"
            size="sm"
            variant="danger"
            :dismissible="false"
            aria-labelledby="ltoRemoveSignedFormDialog-title"
            aria-describedby="ltoRemoveSignedFormDialog-description"
            @cancel="if (busy) $event.preventDefault()"
            @close="if (!busy) pendingRemoveSignedForm = null"
        >
            <x-slot:icon>
                <x-icons.triangle-alert width="19" height="19" />
            </x-slot:icon>
            <x-slot:header>
                <h2 id="ltoRemoveSignedFormDialog-title" class="ui-dialog-title">
                    {{ $isRenewal ? 'Remove signed renewal form?' : 'Remove signed application form?' }}
                </h2>
            </x-slot:header>
            <p id="ltoRemoveSignedFormDialog-description" class="m-0 text-[var(--ui-ink-muted)]">
                This permanently removes the uploaded {{ $isRenewal ? 'Signed Renewal Form' : 'Signed Application Form' }} and clears the populated fields from Contact Number to Residential Address. You will need to re-enter those details before exporting or uploading a new form.
            </p>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" autofocus x-bind:disabled="busy" @click="cancelRemoveSignedForm()">Cancel</x-ui.button>
                <x-ui.button type="button" variant="danger" x-bind:disabled="busy" @click="confirmRemoveSignedForm()">
                    <span x-text="busy ? 'Removing…' : 'Remove Form'">Remove Form</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif
    @if ($isSignedForm && ! $closedRenewal)
        <x-ui.dialog
            id="ltoSignedFormDialog"
            class="dd-manage-dialog lto-signed-upload-dialog"
            size="md"
            variant="info"
            :dismissible="false"
            aria-labelledby="ltoSignedFormDialog-title"
            aria-describedby="ltoSignedFormDialog-description"
            @cancel="if (busy) $event.preventDefault()"
            @close="if (!busy) { $refs.signedUpload.reset(); clearAttachment(); notarizedConfirmed = false; isDragging = false; resetMismatch(); signedUploadToast = null }"
        >
            <x-slot:icon>
                <x-icons.upload width="18" height="18" />
            </x-slot:icon>
            <x-slot:header>
                <h2 id="ltoSignedFormDialog-title" class="ui-dialog-title">Upload Signed &amp; Notarized Form</h2>
                <p id="ltoSignedFormDialog-description" class="ui-dialog-description">
                    {{ $isRenewal ? 'Upload the signed and notarized copy of the LTO renewal form.' : 'Upload the signed and notarized copy of the LTO application form.' }}
                </p>
            </x-slot:header>
            <x-slot:close>
                <button type="button" class="ui-dialog-close" data-dialog-close aria-label="Close dialog" x-bind:disabled="busy">
                    <x-icons.x width="20" height="20" aria-hidden="true" />
                </button>
            </x-slot:close>

            <form id="lto-signed-upload" x-ref="signedUpload" class="lto-signed-upload-form grid gap-4 p-5" method="post" enctype="multipart/form-data"
                action="{{ $saveAction }}"
                @submit.prevent="save($el)" @invalid.capture="showValidationToast($event, true)" :aria-busy="busy">
                @csrf

                <fieldset :disabled="busy" class="grid min-w-0 gap-1.5 border-0 p-0 m-0">
                    <div class="flex items-center justify-between gap-2">
                        <label for="lto-{{ $key }}" class="ui-field-label !mb-0">
                            <span>Signed &amp; Notarized Copy</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <span class="text-[11px] font-medium text-[var(--ui-ink-muted)]">PDF, JPG, or PNG · max 10 MB</span>
                    </div>

                    <input id="lto-{{ $key }}" name="attachments[]" type="file" accept=".pdf,.jpg,.jpeg,.png" required
                        class="sr-only lto-signed-file-input"
                        aria-describedby="lto-{{ $key }}-hint{{ ' ' }}lto-{{ $key }}-error"
                        @change="selectAttachment($event.target)">

                    {{-- Empty State: Centered stacked dropzone (matches existing modal upload design) --}}
                    <label for="lto-{{ $key }}"
                        class="lto-modal-dropzone"
                        :class="{ 'is-dragging': isDragging, 'has-error': Boolean(error) }"
                        x-show="!picked"
                        @dragover.prevent="if (!busy) isDragging = true"
                        @dragleave.prevent="isDragging = false"
                        @drop.prevent="isDragging = false; handleSignedDrop($event)">
                        <span class="lto-modal-dropzone-icon" aria-hidden="true">
                            <x-icons.upload width="20" height="20" />
                        </span>
                        <span class="lto-modal-dropzone-title">
                            Drop your file here, or <span class="text-[var(--ui-cobalt-700)] underline decoration-[var(--ui-cobalt-600)]/40 underline-offset-2">browse</span>
                        </span>
                        <span id="lto-{{ $key }}-hint" class="lto-modal-dropzone-hint">
                            Accepted formats: {{ $item['hint'] }}
                        </span>
                    </label>

                    {{-- Attached State: Clean emerald file card with aligned actions --}}
                    <div class="lto-modal-file-card" x-show="Boolean(picked)" x-cloak>
                        <button type="button" class="lto-modal-file-trigger"
                            :aria-label="'Preview ' + picked"
                            @click="previewAttachment(@js($item['label']))">
                            <span class="lto-modal-file-icon" aria-hidden="true">
                                <x-icons.file-check width="20" height="20" />
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block truncate text-sm font-semibold text-[var(--ui-ink-strong)]" x-text="picked" :title="picked"></span>
                                <span class="block text-xs text-[var(--ui-ink-muted)]" x-text="selectedFileMeta"></span>
                            </span>
                        </button>
                        <div class="lto-modal-file-actions">
                            <button type="button" class="dd-inline-action-link lto-modal-action-view"
                                title="Preview file" aria-label="Preview selected file"
                                @click="previewAttachment(@js($item['label']))">
                                <x-icons.eye width="18" height="18" aria-hidden="true" />
                            </button>
                            <button type="button" class="dd-inline-action-link"
                                title="Replace file" aria-label="Replace selected file"
                                @click="document.getElementById('lto-{{ $key }}')?.click()">
                                <x-icons.refresh-cw width="17" height="17" aria-hidden="true" />
                            </button>
                            <button type="button" class="dd-dropzone-remove lto-modal-action-remove"
                                title="Remove file" aria-label="Remove selected file"
                                @click="clearAttachment()">
                                <x-icons.trash-2 width="17" height="17" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <p id="lto-{{ $key }}-error" class="ui-field-error" role="alert" x-show="error" x-text="error" x-cloak></p>
                </fieldset>

                {{-- Inline upload / OCR progress bar (always visible above modal backdrop) --}}
                <template x-if="signedUploadToast && signedUploadToast.variant === 'loading'">
                    <div class="grid gap-1.5 rounded-lg border border-[#bfdbfe] bg-[#eff6ff] px-3.5 py-2.5" role="status" aria-live="polite">
                        <div class="flex items-center justify-between gap-3 text-xs font-medium text-[var(--ui-ink-strong)]">
                            <span x-text="signedUploadToast.message"></span>
                            <span class="shrink-0 tabular-nums text-[var(--ui-cobalt-700)]" x-text="(signedUploadToast.progress ?? 0) + '%'"></span>
                        </div>
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-white/80" role="progressbar"
                            :aria-valuenow="signedUploadToast.progress ?? 0" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-full rounded-full bg-[var(--ui-cobalt-600)] transition-[width] duration-200 ease-out"
                                :style="{ width: (signedUploadToast.progress ?? 0) + '%' }"></div>
                        </div>
                    </div>
                </template>

                {{-- Inline feedback banner for errors / warnings inside the modal --}}
                <template x-if="signedUploadToast && signedUploadToast.variant !== 'loading' && !hasMismatch">
                    <div class="flex items-start gap-2 rounded-lg border px-3.5 py-2.5 text-xs font-medium"
                        role="alert"
                        :class="{
                            'border-[var(--ui-status-done-accent)] bg-[var(--ui-status-done-bg)] text-[var(--ui-status-done)]': signedUploadToast.variant === 'success',
                            'border-[#f59e0b]/40 bg-[#fffbeb] text-[#92400e]': signedUploadToast.variant === 'warning',
                            'border-[var(--ui-crimson-border)] bg-[var(--ui-status-danger-bg)] text-[var(--ui-status-danger)]': signedUploadToast.variant === 'error'
                        }">
                        <x-icons.triangle-alert width="15" height="15" class="mt-0.5 shrink-0" x-show="signedUploadToast.variant !== 'success'" aria-hidden="true" />
                        <x-icons.circle-check width="15" height="15" class="mt-0.5 shrink-0" x-show="signedUploadToast.variant === 'success'" aria-hidden="true" />
                        <span x-text="signedUploadToast.message"></span>
                    </div>
                </template>

                {{-- Confirmation checkbox row --}}
                <label for="lto-signed-and-notarized"
                    class="lto-modal-confirm-row"
                    :class="{ 'is-checked': notarizedConfirmed }">
                    <span class="relative flex h-[18px] w-[18px] shrink-0 items-center justify-center">
                        <input type="checkbox" id="lto-signed-and-notarized" name="signed_and_notarized" value="1"
                            x-model="notarizedConfirmed" required :disabled="busy"
                            class="peer h-[18px] w-[18px] cursor-pointer appearance-none rounded border border-[var(--ui-input-hover-border,#94a3b8)] bg-[var(--ui-surface)] transition-colors checked:border-[var(--ui-status-done)] checked:bg-[var(--ui-status-done)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)] disabled:cursor-not-allowed disabled:opacity-60">
                        <x-icons.check width="12" height="12" stroke-width="3"
                            class="pointer-events-none absolute text-white opacity-0 transition-opacity peer-checked:opacity-100" />
                    </span>
                    <span class="text-[13px] font-medium leading-snug text-[var(--ui-ink-strong)]">
                        I confirm that this document is signed and notarized.
                        <span class="ui-field-required" aria-hidden="true">*</span>
                    </span>
                </label>

                {{-- OCR Mismatch Warning & Manual Override --}}
                <div x-show="hasMismatch" x-cloak class="grid gap-3 rounded-lg border border-[var(--ui-crimson-border)] bg-[var(--ui-status-danger-bg)] p-3.5 text-sm">
                    <div class="flex items-start gap-2.5 text-[var(--ui-status-danger)]">
                        <x-icons.triangle-alert width="16" height="16" class="mt-0.5 shrink-0" aria-hidden="true" />
                        <div class="grid min-w-0 gap-1">
                            <p class="text-[13px] font-semibold">Document fields mismatched or could not be verified</p>
                            <ul class="list-disc space-y-0.5 pl-4 text-xs">
                                <template x-for="reason in mismatchReasons" :key="reason">
                                    <li x-text="reason"></li>
                                </template>
                            </ul>
                        </div>
                    </div>
                    <label for="lto-manual-override"
                        class="lto-modal-confirm-row is-override"
                        :class="{ 'is-checked': manualOverride }">
                        <span class="relative flex h-[18px] w-[18px] shrink-0 items-center justify-center">
                            <input type="checkbox" id="lto-manual-override" name="manual_override" value="1"
                                x-model="manualOverride" :required="hasMismatch" :disabled="busy"
                                class="peer h-[18px] w-[18px] cursor-pointer appearance-none rounded border border-[var(--ui-input-hover-border,#94a3b8)] bg-[var(--ui-surface)] transition-colors checked:border-[var(--ui-status-done)] checked:bg-[var(--ui-status-done)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)] disabled:cursor-not-allowed disabled:opacity-60">
                            <x-icons.check width="12" height="12" stroke-width="3"
                                class="pointer-events-none absolute text-white opacity-0 transition-opacity peer-checked:opacity-100" />
                        </span>
                        <span class="text-xs font-medium leading-snug text-[var(--ui-ink-strong)]">
                            I have manually checked this document and approve uploading it anyway.
                            <span class="ui-field-required" aria-hidden="true">*</span>
                        </span>
                    </label>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" size="sm" autofocus data-dialog-close x-bind:disabled="busy">Cancel</x-ui.button>
                <x-ui.button type="submit" form="lto-signed-upload" variant="primary" size="sm"
                    x-bind:disabled="busy || !picked || !notarizedConfirmed || (hasMismatch && !manualOverride)">
                    <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                    <span x-text="busy ? 'Uploading…' : 'Upload Document'">Upload Document</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif
</section>
