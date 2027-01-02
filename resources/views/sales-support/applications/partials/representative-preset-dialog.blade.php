@php
    $directoryPresetStoreUrl = route('sales-support.documents.presets.store', \App\Models\LtoPreset::SLUG_AUTHORIZED_REPRESENTATIVES);
@endphp

<x-ui.dialog
    id="ltoRepresentativePresetDialog"
    x-ref="representativePresetDialog"
    class="dd-manage-dialog"
    aria-labelledby="lto-rep-preset-title"
    aria-describedby="lto-rep-preset-description"
    size="lg"
    :dismissible="false"
    @cancel="if (presetSaving) $event.preventDefault()"
    @close="resetRepresentativePresetDialogState()"
>
    <x-slot:icon>
        <x-icons.user-round width="18" height="18" />
    </x-slot:icon>

    <x-slot:header>
        <h2 id="lto-rep-preset-title" class="ui-dialog-title"
            x-text="repModalView === 'create' ? 'New Authorized Representative Preset' : (repModalView === 'edit' ? 'Edit Authorized Representative Preset' : 'Authorized Representatives')">
            Authorized Representatives
        </h2>
        <p id="lto-rep-preset-description" class="ui-dialog-description"
            x-text="repModalView === 'list'
                ? 'Manage saved authorized representative profiles and ID documents synced with Documents Directory.'
                : 'Save details and at least one ID document for LTO applications and renewals.'">
            Manage saved authorized representative profiles and ID documents synced with Documents Directory.
        </p>
    </x-slot:header>

    <x-slot:close>
        <button type="button" class="ui-dialog-close" data-dialog-close aria-label="Close dialog" x-bind:disabled="presetSaving">
            <x-icons.x width="20" height="20" aria-hidden="true" />
        </button>
    </x-slot:close>

    {{-- Top Pinned Action Bar (List view only: count + New Preset button) --}}
    <div class="dd-manage-toolbar" x-show="repModalView === 'list'">
        <span class="text-xs font-medium tabular-nums text-[var(--ui-ink-muted)]"
            x-text="`${representativePresets.length} ${representativePresets.length === 1 ? 'preset' : 'presets'}`"></span>
        <x-ui.button type="button" variant="primary" size="sm" x-bind:disabled="presetSaving" @click="openCreateRepresentativePreset()">
            <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
            New Preset
        </x-ui.button>
    </div>

    {{-- Scrollable Body --}}
    <div class="dd-manage-scroll">
        {{-- Status / Feedback Banner --}}
        <div
            class="mb-3 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-800"
            role="status"
            aria-live="polite"
            x-show="presetFeedback !== ''"
            x-cloak
        >
            <x-icons.circle-check width="15" height="15" class="shrink-0 text-emerald-600" aria-hidden="true" />
            <span x-text="presetFeedback"></span>
        </div>

        <div
            class="mb-3 flex items-start gap-2 rounded-lg border border-[var(--ui-crimson-border)] bg-[var(--ui-status-danger-bg)] px-3.5 py-2.5 text-xs font-medium text-[var(--ui-status-danger)]"
            role="alert"
            x-show="presetError !== ''"
            x-cloak
        >
            <x-icons.triangle-alert width="15" height="15" class="mt-0.5 shrink-0" aria-hidden="true" />
            <span x-text="presetError"></span>
        </div>

        {{-- LIST VIEW: Compact, aligned profile cards with side-by-side Designation & Residential Address --}}
        <div x-show="repModalView === 'list'" class="grid gap-3">
            <template x-if="representativePresets.length === 0">
                <div class="rounded-xl border border-dashed border-[var(--ui-border-strong)] bg-[var(--ui-surface-subtle)] px-6 py-10 text-center">
                    <span class="mx-auto mb-2.5 flex h-10 w-10 items-center justify-center rounded-full border border-[var(--ui-border)] bg-[var(--ui-surface)] text-[var(--ui-ink-muted)]">
                        <x-icons.user-round width="18" height="18" aria-hidden="true" />
                    </span>
                    <p class="text-sm font-semibold text-[var(--ui-ink-strong)]">No presets saved yet</p>
                    <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Click <strong>New Preset</strong> above to add a reusable representative profile and ID documents.</p>
                </div>
            </template>

            <template x-for="preset in representativePresets" :key="preset.id">
                <article class="overflow-hidden rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface)] transition-colors hover:border-[var(--ui-border-strong)]">
                    <header class="flex items-center justify-between gap-3 border-b border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] px-3.5 py-2.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] text-[var(--ui-ink-strong)]" aria-hidden="true">
                                <x-icons.user-round width="15" height="15" />
                            </span>
                            <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                                <h3 class="truncate text-sm font-bold text-[var(--ui-ink-strong)]" x-text="preset.representative" :title="preset.representative"></h3>
                                <span class="ui-badge ui-badge-neutral ui-badge-sm" x-show="preset.is_default" x-cloak>Default</span>
                                <span class="ui-badge ui-badge-info ui-badge-sm" x-show="isPresetSelected(preset)" x-cloak>Selected</span>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-1">
                            <button type="button" class="dd-manage-row-btn"
                                :aria-label="'Edit ' + preset.representative"
                                :disabled="presetSaving"
                                @click="openEditRepresentativePreset(preset)">
                                <x-icons.pencil width="13" height="13" aria-hidden="true" />
                                <span>Edit</span>
                            </button>
                            <button type="button" class="dd-manage-row-btn is-danger"
                                :aria-label="'Remove ' + preset.representative"
                                :disabled="presetSaving"
                                @click="requestDeleteRepresentativePreset(preset.id)">
                                <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                                <span>Remove</span>
                            </button>
                        </div>
                    </header>

                    {{-- Inline Delete Confirmation --}}
                    <template x-if="String(confirmingDeletePresetId) === String(preset.id)">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-red-100 bg-red-50 px-3.5 py-2.5">
                            <p class="text-xs font-medium text-red-800">
                                Permanently delete <strong x-text="preset.representative"></strong> and its preset IDs? Existing submitted applications are not affected.
                            </p>
                            <div class="flex shrink-0 items-center gap-2">
                                <x-ui.button type="button" size="sm" variant="secondary"
                                    x-bind:disabled="presetSaving" @click="cancelDeleteRepresentativePreset()">
                                    Cancel
                                </x-ui.button>
                                <x-ui.button type="button" size="sm" variant="danger"
                                    x-bind:disabled="presetSaving" @click="confirmDeleteRepresentativePreset(preset.id)">
                                    <span x-text="presetSaving ? 'Deleting…' : 'Delete'">Delete</span>
                                </x-ui.button>
                            </div>
                        </div>
                    </template>

                    <div class="grid gap-3 px-3.5 py-3">
                        {{-- Designation & Residential Address side-by-side --}}
                        <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-xs sm:grid-cols-3">
                            <div class="min-w-0">
                                <dt class="text-[10.5px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Designation</dt>
                                <dd class="mt-0.5 break-words font-medium text-[var(--ui-ink-strong)]" x-text="preset.designation || '—'"></dd>
                            </div>
                            <div class="min-w-0 sm:col-span-2">
                                <dt class="text-[10.5px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Residential Address</dt>
                                <dd class="mt-0.5 break-words text-[var(--ui-ink-strong)]" x-text="preset.residential_address || '—'"></dd>
                            </div>
                        </dl>

                        {{-- Clickable Authorized IDs --}}
                        <template x-if="Array.isArray(preset.id_documents) && preset.id_documents.length > 0">
                            <div class="border-t border-[var(--ui-divider)] pt-2.5">
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <span class="text-[10.5px] font-semibold uppercase tracking-wide text-[var(--ui-ink-muted)]">Authorized IDs</span>
                                    <span class="text-[11px] tabular-nums text-[var(--ui-ink-muted)]" x-text="`${preset.id_documents.length} ${preset.id_documents.length === 1 ? 'file' : 'files'}`"></span>
                                </div>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <template x-for="doc in preset.id_documents" :key="doc.id">
                                        <button type="button"
                                            class="group flex min-w-0 w-full items-center gap-2.5 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-2.5 py-2 text-left transition-colors hover:border-[var(--ui-cobalt-600)] hover:bg-[var(--ui-cobalt-soft)]/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)]"
                                            :aria-label="'View ' + doc.name"
                                            :title="'View ' + doc.name"
                                            @click="previewAttachment(preset.representative + ' — ' + doc.name, doc)">
                                            <template x-if="doc.is_image && doc.preview_url">
                                                <img :src="doc.preview_url" :alt="doc.name" class="h-8 w-8 shrink-0 rounded border border-[var(--ui-border)] object-cover" loading="lazy">
                                            </template>
                                            <template x-if="doc.is_pdf">
                                                <span class="flex h-8 w-8 shrink-0 flex-col items-center justify-center rounded border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                                    <x-icons.file-text width="13" height="13" />
                                                    <span class="text-[8px] font-extrabold leading-none">PDF</span>
                                                </span>
                                            </template>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-xs font-semibold text-[var(--ui-ink-strong)] group-hover:text-[var(--ui-cobalt-700)] group-hover:underline" x-text="doc.name"></span>
                                                <span class="block text-[11px] text-[var(--ui-ink-muted)]" x-text="(doc.is_pdf ? 'PDF' : 'Image') + (doc.size_label ? ' · ' + doc.size_label : '')"></span>
                                            </span>
                                            <x-icons.eye width="14" height="14" class="shrink-0 text-[var(--ui-ink-subtle)] group-hover:text-[var(--ui-cobalt-700)]" aria-hidden="true" />
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </article>
            </template>
        </div>

        {{-- CREATE / EDIT FORM VIEW (matches Documents Directory Authorized Representative modal) --}}
        <form
            id="lto-representative-preset-form"
            x-show="repModalView !== 'list'"
            x-cloak
            class="grid gap-4"
            novalidate
            data-directory-store-url="{{ $directoryPresetStoreUrl }}"
            @submit.prevent="submitRepresentativePresetForm()"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="ui-field">
                    <label for="lto-preset-representative" class="ui-field-label mb-1.5">
                        <span>Authorized Representative Name</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                    </label>
                    <x-ui.input
                        id="lto-preset-representative"
                        x-ref="newPresetRepresentativeInput"
                        name="name"
                        x-model="repFormName"
                        maxlength="255"
                        autocomplete="off"
                        required
                        placeholder="e.g. Corazon G. Ortega"
                        @input="presetError = ''"
                    />
                </div>

                <div class="ui-field">
                    <label for="lto-preset-designation" class="ui-field-label mb-1.5">
                        <span>Designation</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                    </label>
                    <x-ui.input
                        id="lto-preset-designation"
                        name="designation"
                        x-model="repFormDesignation"
                        maxlength="255"
                        autocomplete="off"
                        required
                        placeholder="e.g. VP Sales Support"
                        @input="presetError = ''"
                    />
                </div>

                <div class="ui-field sm:col-span-2">
                    <label for="lto-preset-address" class="ui-field-label mb-1.5">
                        <span>Residential Address</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                    </label>
                    <x-ui.input
                        id="lto-preset-address"
                        name="residential_address"
                        x-model="repFormAddress"
                        maxlength="300"
                        autocomplete="off"
                        required
                        placeholder="Complete residential address for the printable affidavit"
                        @input="presetError = ''"
                    />
                </div>
            </div>

            {{-- Multi-ID Uploader (same design as Documents Directory modal) --}}
            <div class="grid gap-3 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-bold text-[var(--ui-ink-strong)]">
                            Authorized IDs
                            <span class="ui-field-required" aria-hidden="true" x-show="repFormRequiresIds()">*</span>
                        </h4>
                        <p class="mt-0.5 text-[11px] text-[var(--ui-ink-muted)]">
                            Upload one or more IDs (PDF, JPG, or PNG · max 10 MB each). Click any file to preview.
                        </p>
                    </div>
                    <x-ui.button type="button" size="sm" variant="secondary"
                        @click="triggerRepAddIds()" x-bind:disabled="presetSaving || repFormTotalIdCount() >= 10">
                        <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                        Add ID
                    </x-ui.button>
                </div>

                <input type="file" x-ref="repIdPicker" accept=".pdf,.jpg,.jpeg,.png" multiple class="sr-only" @change="handleRepIdPick($event)">

                {{-- Existing Saved IDs (Edit mode, clickable to preview) --}}
                <template x-for="doc in repFormExistingIds" :key="'rep-ex-' + doc.id">
                    <div class="flex items-center gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2"
                        :class="{ 'opacity-50': repFormRemovedIdKeys.includes(doc.id) }">
                        <button type="button"
                            class="flex min-w-0 flex-1 items-center gap-3 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)]"
                            :aria-label="'View ' + doc.name"
                            @click="previewAttachment((repFormName || 'Authorized Representative') + ' — ' + doc.name, doc)">
                            <template x-if="doc.is_image && doc.preview_url">
                                <img :src="doc.preview_url" :alt="doc.name" class="h-10 w-10 shrink-0 rounded-md border border-[var(--ui-border)] object-cover">
                            </template>
                            <template x-if="doc.is_pdf">
                                <span class="flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                    <x-icons.file-text width="15" height="15" />
                                    <span class="text-[9px] font-extrabold leading-none">PDF</span>
                                </span>
                            </template>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-xs font-semibold text-[var(--ui-ink-strong)] hover:text-[var(--ui-cobalt-700)] hover:underline"
                                    :class="{ 'line-through': repFormRemovedIdKeys.includes(doc.id) }" x-text="doc.name"></span>
                                <span class="block text-[11px] text-[var(--ui-ink-muted)]"
                                    x-text="repFormRemovedIdKeys.includes(doc.id) ? 'Will be removed on save' : ((doc.is_pdf ? 'PDF' : 'Image') + (doc.size_label ? ' · ' + doc.size_label : ''))"></span>
                            </span>
                        </button>
                        <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm shrink-0"
                            @click="repFormRemovedIdKeys.includes(doc.id) ? toggleRemoveRepExistingId(doc.id) : openDocumentRemovalDialog({ fileName: doc.name, label: 'Authorized Representative ID', onConfirm: () => toggleRemoveRepExistingId(doc.id) })"
                            x-text="repFormRemovedIdKeys.includes(doc.id) ? 'Undo' : 'Remove'"></button>
                    </div>
                </template>

                {{-- Newly Staged IDs (clickable to preview) --}}
                <template x-for="item in repFormStagedIds" :key="item.uid">
                    <div class="flex items-center gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] px-3 py-2">
                        <button type="button"
                            class="flex min-w-0 flex-1 items-center gap-3 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)]"
                            :aria-label="'Preview ' + item.name"
                            @click="previewAttachment((repFormName || 'Authorized Representative') + ' — ' + item.name, { name: item.name, file: item.file })">
                            <template x-if="item.isImage">
                                <img :src="item.objectUrl" :alt="item.name" class="h-10 w-10 shrink-0 rounded-md border border-[var(--ui-border)] object-cover">
                            </template>
                            <template x-if="item.isPdf">
                                <span class="flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]">
                                    <x-icons.file-text width="15" height="15" />
                                    <span class="text-[9px] font-extrabold leading-none">PDF</span>
                                </span>
                            </template>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-xs font-semibold text-[var(--ui-ink-strong)] hover:text-[var(--ui-cobalt-700)] hover:underline" x-text="item.name"></span>
                                <span class="block text-[11px] text-[var(--ui-ink-muted)]"
                                    x-text="(item.isPdf ? 'PDF' : 'Image') + (item.sizeLabel ? ' · ' + item.sizeLabel : '') + ' · Ready to upload'"></span>
                            </span>
                        </button>
                        <button type="button" class="dd-dropzone-remove shrink-0" title="Remove staged ID" aria-label="Remove staged ID" @click="removeRepStagedId(item.uid)">
                            <x-icons.x width="15" height="15" />
                        </button>
                    </div>
                </template>

                {{-- Empty State --}}
                <template x-if="repFormTotalIdCount() === 0">
                    <button type="button" @click="triggerRepAddIds()"
                        class="flex flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-[var(--ui-surface)] px-4 py-6 text-center transition-colors hover:border-[var(--ui-cobalt-600)] hover:bg-[var(--ui-cobalt-soft)]/30">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] text-[var(--ui-cobalt-700)]">
                            <x-icons.plus width="18" height="18" aria-hidden="true" />
                        </span>
                        <span class="text-xs font-semibold text-[var(--ui-ink-strong)]">Add ID document(s)</span>
                        <span class="text-[11px] text-[var(--ui-ink-muted)]">PDF files show a PDF icon; JPG/PNG images show a thumbnail preview</span>
                    </button>
                </template>
            </div>
        </form>
    </div>

    <x-slot:footer>
        <template x-if="repModalView === 'list'">
            <div class="flex w-full items-center justify-end gap-2">
                <x-ui.button type="button" variant="secondary" autofocus data-dialog-close x-bind:disabled="presetSaving">
                    Cancel
                </x-ui.button>
                <x-ui.button type="button" variant="primary" data-dialog-close x-bind:disabled="presetSaving">
                    Save
                </x-ui.button>
            </div>
        </template>
        <template x-if="repModalView !== 'list'">
            <div class="flex w-full items-center justify-between gap-2">
                <x-ui.button type="button" variant="secondary" x-bind:disabled="presetSaving" @click="returnToRepresentativePresetList()">
                    <x-slot:icon><x-icons.arrow-left width="14" height="14" /></x-slot:icon>
                    Back
                </x-ui.button>
                <div class="flex items-center gap-2">
                    <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="presetSaving">
                        Cancel
                    </x-ui.button>
                    <x-ui.button type="submit" form="lto-representative-preset-form" variant="primary" x-bind:disabled="presetSaving">
                        <span x-text="presetSaving ? 'Saving…' : (repModalView === 'edit' ? 'Save Changes' : 'Save Preset')">Save Preset</span>
                    </x-ui.button>
                </div>
            </div>
        </template>
    </x-slot:footer>
</x-ui.dialog>
