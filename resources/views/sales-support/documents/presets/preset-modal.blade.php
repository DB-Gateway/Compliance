@php
    $storeUrl = route('sales-support.documents.presets.store', $categorySlug);
    $failedEditPreset = old('_preset_modal') === '1' && old('_preset_mode') === 'edit'
        ? $presets->firstWhere('id', (int) old('_preset_id'))
        : null;
    $initialPresetForm = [
        'mode' => $failedEditPreset ? 'edit' : 'create',
        'preset' => $failedEditPreset,
        'name' => old('name', $failedEditPreset['name'] ?? ''),
        'designation' => old('designation', $failedEditPreset['designation'] ?? ''),
        'residentialAddress' => old('residential_address', $failedEditPreset['residential_address'] ?? ''),
        'removedIdKeys' => array_values(array_filter((array) old('remove_id_document_ids', []), 'is_string')),
        'removeCertificate' => old('remove_secretary_certificate') === '1',
    ];
@endphp

<div x-data="ltoPresetModal(@js($storeUrl), @js($initialPresetForm))"
    @lto-preset-open-create.window="openCreate()"
    @lto-preset-open-edit.window="openEdit($event.detail)"
    @lto-preset-open-delete.window="openDelete($event.detail)">

    <x-ui.dialog id="lto-preset-modal" :title="'New '.$folder['singular'].' Preset'" size="lg" variant="info"
        :open="$errors->any() && old('_preset_modal') === '1'">
        <x-slot:icon>
            <x-dynamic-component :component="'icons.'.$folder['icon']" width="19" height="19" />
        </x-slot:icon>

        <form id="lto-preset-form" method="post" :action="formAction" enctype="multipart/form-data"
            class="grid gap-4" @submit="handleSubmit($event)">
            @csrf
            <input type="hidden" name="_preset_modal" value="1">
            <input type="hidden" name="_preset_mode" :value="mode">
            <input type="hidden" name="_preset_id" :value="editingPresetId || ''">
            <template x-if="mode === 'edit'">
                <input type="hidden" name="_method" value="PATCH">
            </template>

            <div class="flex items-center justify-between border-b border-[var(--ui-border)] pb-2">
                <p class="text-xs text-[var(--ui-ink-muted)]" x-show="mode === 'edit'" x-cloak>Update saved details and ID attachments for this preset.</p>
                <p class="text-xs text-[var(--ui-ink-muted)]" x-show="mode !== 'edit'">{{ $folder['description'] }}</p>
                <span class="dr-site-chip shrink-0" x-text="mode === 'edit' ? 'Editing' : 'New Preset'"></span>
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2">
                <x-ui.field :label="$isRepresentative ? 'Authorized Representative Name' : 'Corporate Secretary Name'" for="preset-name" required>
                    <x-ui.input id="preset-name" name="name" x-model="presetName" maxlength="255" required
                        :placeholder="$isRepresentative ? 'e.g. Corazon G. Ortega' : 'e.g. Cesario B. Bruan Jr.'" />
                </x-ui.field>

                <x-ui.field label="Designation" for="preset-designation" :required="$isRepresentative">
                    <x-ui.input id="preset-designation" name="designation" x-model="designation" maxlength="255"
                        :required="$isRepresentative"
                        :placeholder="$isRepresentative ? 'e.g. VP Sales Support' : 'e.g. Corporate Secretary (optional)'" />
                </x-ui.field>

                @if ($isRepresentative)
                    <x-ui.field label="Residential Address" for="preset-residential-address" required class="sm:col-span-2">
                        <x-ui.input id="preset-residential-address" name="residential_address" x-model="residentialAddress"
                            maxlength="300" required placeholder="Complete residential address for the printable affidavit" />
                    </x-ui.field>
                @endif
            </div>

            @if (! $isRepresentative)
                <div class="grid gap-2 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-[var(--ui-ink-strong)]">Secretary's Certificate (Notarized)</h4>
                            <p class="text-[11px] text-[var(--ui-ink-muted)]">Optional · PDF, JPG, or PNG up to 10 MB</p>
                        </div>
                        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="triggerCertificatePick()">
                            <x-icons.plus width="14" height="14" />
                            <span x-text="stagedCertificate || (existingCertificate && !removeCertificate) ? 'Replace' : 'Add Certificate'"></span>
                        </button>
                    </div>

                    <input type="file" x-ref="certPicker" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" @change="handleCertificatePick($event)">
                    <input type="file" x-ref="certSubmitInput" name="secretary_certificate" class="sr-only">
                    <input type="hidden" name="remove_secretary_certificate" :value="removeCertificate ? '1' : '0'">

                    <template x-if="stagedCertificate">
                        <div class="flex items-center gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2">
                            <template x-if="stagedCertificate.isImage">
                                <img :src="stagedCertificate.objectUrl" :alt="stagedCertificate.name" class="h-10 w-10 shrink-0 rounded-md border border-[var(--ui-border)] object-cover">
                            </template>
                            <template x-if="stagedCertificate.isPdf">
                                <span class="flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                    <x-icons.file-text width="15" height="15" />
                                    <span class="text-[9px] font-extrabold leading-none">PDF</span>
                                </span>
                            </template>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-semibold text-[var(--ui-ink-strong)]" x-text="stagedCertificate.name"></p>
                                <p class="text-[11px] text-[var(--ui-ink-muted)]" x-text="'Ready to upload · ' + stagedCertificate.sizeLabel"></p>
                            </div>
                            <button type="button" class="pl-fm-icon-action" title="Remove file" aria-label="Remove staged certificate" @click="clearStagedCertificate()">
                                <x-icons.x width="15" height="15" />
                            </button>
                        </div>
                    </template>

                    <template x-if="!stagedCertificate && existingCertificate">
                        <div class="flex items-center gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2"
                            :class="{ 'opacity-50 line-through': removeCertificate }">
                            <template x-if="existingCertificate.is_image">
                                <img :src="existingCertificate.preview_url" :alt="existingCertificate.name" class="h-10 w-10 shrink-0 rounded-md border border-[var(--ui-border)] object-cover">
                            </template>
                            <template x-if="existingCertificate.is_pdf">
                                <span class="flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                    <x-icons.file-text width="15" height="15" />
                                    <span class="text-[9px] font-extrabold leading-none">PDF</span>
                                </span>
                            </template>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-semibold text-[var(--ui-ink-strong)]" x-text="existingCertificate.name"></p>
                                <p class="text-[11px] text-[var(--ui-ink-muted)]" x-text="removeCertificate ? 'Will be removed on save' : (existingCertificate.size_label || 'Saved file')"></p>
                            </div>
                            <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm"
                                @click="removeCertificate ? (removeCertificate = false) : requestRemovePresetDoc(existingCertificate.name, 'Secretary\'s Certificate', () => { removeCertificate = true })"
                                x-text="removeCertificate ? 'Undo' : 'Remove'"></button>
                        </div>
                    </template>
                </div>
            @endif

            {{-- Multi-ID Uploader with + Add ID button, PDF icons, and live image thumbnails --}}
            <div class="grid gap-2.5 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-bold text-[var(--ui-ink-strong)]">
                            {{ $isRepresentative ? 'Authorized IDs' : 'Corporate Secretary IDs' }}
                            <span class="ui-field-required" aria-hidden="true">*</span>
                        </h4>
                        <p class="text-[11px] text-[var(--ui-ink-muted)]">
                            Upload one or more IDs (PDF, JPG, or PNG · max 10 MB each). Use <strong>+ Add ID</strong> to attach additional IDs.
                        </p>
                    </div>
                    <button type="button" id="lto-preset-add-id-btn" class="ui-btn ui-btn-secondary ui-btn-sm"
                        @click="triggerAddIds()" :disabled="totalIdCount() >= 10">
                        <x-icons.plus width="14" height="14" />
                        Add ID
                    </button>
                </div>

                <input type="file" x-ref="idPicker" accept=".pdf,.jpg,.jpeg,.png" multiple class="sr-only" @change="handleIdPick($event)">
                <input type="file" x-ref="idSubmitInput" name="id_documents[]" multiple class="sr-only">

                <template x-for="docId in removedIdKeys" :key="'rm-' + docId">
                    <input type="hidden" name="remove_id_document_ids[]" :value="docId">
                </template>

                {{-- Existing saved IDs (Edit mode) --}}
                <template x-for="doc in existingIds" :key="'existing-' + doc.id">
                    <div class="flex items-center gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2"
                        :class="{ 'opacity-50': removedIdKeys.includes(doc.id) }">
                        <template x-if="doc.is_image">
                            <img :src="doc.preview_url" :alt="doc.name" class="h-11 w-11 shrink-0 rounded-md border border-[var(--ui-border)] object-cover">
                        </template>
                        <template x-if="doc.is_pdf">
                            <span class="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                <x-icons.file-text width="16" height="16" />
                                <span class="text-[9px] font-extrabold leading-none">PDF</span>
                            </span>
                        </template>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold text-[var(--ui-ink-strong)]"
                                :class="{ 'line-through': removedIdKeys.includes(doc.id) }" x-text="doc.name"></p>
                            <p class="text-[11px] text-[var(--ui-ink-muted)]"
                                x-text="removedIdKeys.includes(doc.id) ? 'Will be removed on save' : ((doc.is_pdf ? 'PDF' : 'Image') + (doc.size_label ? ' · ' + doc.size_label : ''))"></p>
                        </div>
                        <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm"
                            @click="removedIdKeys.includes(doc.id) ? toggleRemoveExistingId(doc.id) : requestRemovePresetDoc(doc.name, @js($isRepresentative ? 'Authorized Representative ID' : 'Corporate Secretary ID'), () => toggleRemoveExistingId(doc.id))"
                            x-text="removedIdKeys.includes(doc.id) ? 'Undo' : 'Remove'"></button>
                    </div>
                </template>

                {{-- Newly staged IDs with live thumbnails / PDF icons --}}
                <template x-for="item in stagedIds" :key="item.uid">
                    <div class="flex items-center gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2">
                        <template x-if="item.isImage">
                            <img :src="item.objectUrl" :alt="item.name" class="h-11 w-11 shrink-0 rounded-md border border-[var(--ui-border)] object-cover">
                        </template>
                        <template x-if="item.isPdf">
                            <span class="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                <x-icons.file-text width="16" height="16" />
                                <span class="text-[9px] font-extrabold leading-none">PDF</span>
                            </span>
                        </template>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold text-[var(--ui-ink-strong)]" x-text="item.name"></p>
                            <p class="text-[11px] text-[var(--ui-ink-muted)]"
                                x-text="(item.isPdf ? 'PDF' : 'Image') + (item.sizeLabel ? ' · ' + item.sizeLabel : '') + ' · Ready to upload'"></p>
                        </div>
                        <button type="button" class="pl-fm-icon-action" title="Remove ID" aria-label="Remove staged ID" @click="removeStagedId(item.uid)">
                            <x-icons.x width="15" height="15" />
                        </button>
                    </div>
                </template>

                {{-- Empty drop/add prompt when no IDs yet --}}
                <template x-if="totalIdCount() === 0">
                    <button type="button" @click="triggerAddIds()"
                        class="flex flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-[var(--ui-surface)] px-4 py-5 text-center transition-colors hover:border-[var(--ui-cobalt-600)] hover:bg-[var(--ui-surface-subtle)]">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[var(--ui-surface-subtle)] text-[var(--ui-cobalt-700)]">
                            <x-icons.plus width="18" height="18" />
                        </span>
                        <span class="text-xs font-semibold text-[var(--ui-ink-strong)]">Add ID document(s)</span>
                        <span class="text-[11px] text-[var(--ui-ink-muted)]">PDF files show a PDF icon; JPG/PNG images show a thumbnail preview</span>
                    </button>
                </template>
            </div>

            <div x-show="clientError" x-cloak>
                <x-ui.alert variant="danger"><span x-text="clientError"></span></x-ui.alert>
            </div>
            @if ($errors->any())
                <x-ui.alert variant="danger">{{ $errors->first() }}</x-ui.alert>
            @endif
        </form>

        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" @click="$el.closest('dialog').close()">Cancel</x-ui.button>
            <x-ui.button form="lto-preset-form" variant="primary">
                <span x-text="mode === 'edit' ? 'Save Changes' : 'Save Preset'"></span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>

    {{-- Delete Confirmation Dialog --}}
    <x-ui.dialog id="lto-preset-delete-modal" title="Delete preset?" size="sm">
        <form id="lto-preset-delete-form" method="post" :action="deleteTarget?.delete_url || ''">
            @csrf
            @method('DELETE')
            <input type="hidden" name="confirm" value="1">
            <p class="break-words text-sm">
                Permanently delete <strong x-text="deleteTarget?.name || ''"></strong> and its saved preset documents?
            </p>
            <p class="mt-2 text-xs text-[var(--ui-ink-muted)]">
                Existing LTO applications and renewals that already copied this data will not be affected.
            </p>
        </form>
        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" autofocus @click="$el.closest('dialog').close()">Cancel</x-ui.button>
            <x-ui.button form="lto-preset-delete-form" variant="danger">Delete Preset</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>

    {{-- Remove Saved Preset Document Confirmation Dialog --}}
    <x-ui.dialog
        id="lto-preset-remove-doc-modal"
        size="sm"
        variant="danger"
        :dismissible="false"
        aria-labelledby="lto-preset-remove-doc-title"
        aria-describedby="lto-preset-remove-doc-description"
        @close="pendingRemoveDoc = null"
    >
        <x-slot:icon>
            <x-icons.triangle-alert width="19" height="19" />
        </x-slot:icon>
        <x-slot:header>
            <h2 id="lto-preset-remove-doc-title" class="ui-dialog-title">Remove uploaded document?</h2>
        </x-slot:header>
        <p id="lto-preset-remove-doc-description" class="m-0 text-[var(--ui-ink-muted)]">
            Remove <strong class="break-words text-[var(--ui-ink-strong)]" x-text="pendingRemoveDoc?.fileName || 'this file'"></strong>
            from <span x-text="pendingRemoveDoc?.label || 'this preset'"></span>?
            Save the preset to apply this removal.
        </p>
        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" autofocus @click="cancelRemovePresetDoc()">Cancel</x-ui.button>
            <x-ui.button type="button" variant="danger" @click="confirmRemovePresetDoc()">Remove Document</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
