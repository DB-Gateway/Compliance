<x-ui.dialog
    id="addDealerDocumentDialog"
    x-ref="additionalDocumentDialog"
    class="dd-manage-dialog"
    aria-labelledby="addDealerDocumentDialog-title"
    aria-describedby="addDealerDocumentDialog-description"
    size="lg"
    :dismissible="false"
    @cancel="if (isSubmitting) $event.preventDefault()"
>
    <x-slot:icon>
        <x-icons.file-text width="18" height="18" />
    </x-slot:icon>

    <x-slot:header>
        <h2 id="addDealerDocumentDialog-title" class="ui-dialog-title">Manage Additional Documents</h2>
        <p id="addDealerDocumentDialog-description" class="ui-dialog-description">
            Add custom document requirements for this dealer, rename existing rows, or remove documents you no longer need.
        </p>
    </x-slot:header>

    {{-- Pinned Composer --}}
    <form id="add-dealer-document-form" class="dd-manage-composer" @submit.prevent="addAdditionalDocument()">
        <div class="mb-1.5 flex items-center justify-between gap-2">
            <label for="additional-document-name" class="text-xs font-semibold text-[var(--ui-ink-strong)]">
                New document name
            </label>
            <span class="text-[11px] tabular-nums text-[var(--ui-ink-subtle)]"
                x-text="`${(newAdditionalDocument.name || '').trim().length} / 160`">0 / 160</span>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.input
                id="additional-document-name"
                x-ref="additionalDocumentName"
                class="min-w-0 flex-1 bg-[var(--ui-surface)]"
                placeholder="e.g., Certificate of Registration"
                x-model="newAdditionalDocument.name"
                @input="additionalDocumentNameError = ''; additionalDocumentFeedback = ''"
                x-bind:aria-invalid="additionalDocumentNameError ? 'true' : null"
                aria-describedby="additional-document-name-error"
                maxlength="160"
                autocomplete="off"
                autofocus
            />
            <x-ui.button type="submit" variant="primary" size="sm" class="shrink-0"
                x-bind:disabled="isSubmitting || !(newAdditionalDocument.name || '').trim()">
                <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                Add
            </x-ui.button>
        </div>
        <div class="mt-2 flex flex-wrap items-center gap-4 text-xs text-[var(--ui-ink-muted)]">
            <span class="font-medium text-[var(--ui-ink-subtle)]">Include fields:</span>
            <label class="inline-flex cursor-pointer items-center gap-1.5">
                <input type="checkbox" class="rounded border-slate-400" x-model="newAdditionalDocument.has_validity">
                <span>Validity Date</span>
            </label>
            <label class="inline-flex cursor-pointer items-center gap-1.5">
                <input type="checkbox" class="rounded border-slate-400" x-model="newAdditionalDocument.has_document_number">
                <span>Document Number</span>
            </label>
        </div>
        <p id="additional-document-name-error" class="ui-field-error mt-1.5" role="alert"
            x-show="additionalDocumentNameError" x-text="additionalDocumentNameError" x-cloak></p>
    </form>

    {{-- Single Scrollable List --}}
    <div class="dd-manage-scroll">
        <div
            class="mb-3 flex items-center gap-2 rounded-[var(--ui-radius-md)] border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800"
            role="status"
            aria-live="polite"
            x-show="additionalDocumentFeedback !== ''"
            x-cloak
        >
            <x-icons.circle-check width="14" height="14" class="shrink-0 text-emerald-600" aria-hidden="true" />
            <span x-text="additionalDocumentFeedback"></span>
        </div>

        <p class="ui-field-error mb-3" role="alert" x-show="additionalDocumentRemovalError" x-text="additionalDocumentRemovalError" x-cloak></p>

        <div class="overflow-hidden rounded-[var(--ui-radius-md)] border border-[var(--ui-border)] bg-[var(--ui-surface)]">
            <template x-if="documents.additional_documents.length === 0">
                <p class="px-4 py-8 text-center text-xs text-[var(--ui-ink-muted)]">
                    No additional documents added to this dealer yet. Add one above.
                </p>
            </template>

            <ul class="divide-y divide-[var(--ui-divider)]" x-show="documents.additional_documents.length > 0">
                <template x-for="item in documents.additional_documents" :key="item.id">
                    <li class="px-3.5 py-2.5 transition-colors hover:bg-[var(--ui-surface-subtle)]/50">
                        {{-- Inline Rename --}}
                        <template x-if="renamingAdditionalDocId === item.id">
                            <form class="flex items-center gap-2" @submit.prevent="saveRenameAdditionalDocument(item)">
                                <input
                                    type="text"
                                    class="ui-input !py-1.5 text-sm min-w-0 flex-1"
                                    maxlength="160"
                                    aria-label="New document name"
                                    x-model="renameAdditionalDocValue"
                                    @keydown.escape.prevent="cancelRenameAdditionalDocument()"
                                    x-init="$nextTick(() => { $el.focus(); $el.select(); })"
                                    required
                                >
                                <x-ui.button type="submit" size="sm" variant="primary"
                                    x-bind:disabled="isSubmitting || renameAdditionalDocValue.trim() === ''">Save</x-ui.button>
                                <x-ui.button type="button" size="sm" variant="secondary"
                                    @click="cancelRenameAdditionalDocument()">Cancel</x-ui.button>
                            </form>
                        </template>

                        {{-- Inline Delete Confirmation --}}
                        <template x-if="confirmingDeleteAdditionalDocId === item.id && renamingAdditionalDocId !== item.id">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[var(--ui-radius-sm)] bg-red-50 px-3 py-1.5">
                                <span class="text-xs font-medium text-red-800">
                                    Remove <strong x-text="item.name"></strong> from this dealer?
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <x-ui.button type="button" size="sm" variant="secondary"
                                        x-bind:disabled="isSubmitting" @click="confirmingDeleteAdditionalDocId = ''">Cancel</x-ui.button>
                                    <x-ui.button type="button" size="sm" variant="danger"
                                        x-bind:disabled="isSubmitting" @click="removeAdditionalDocumentIds([item.id])">
                                        <span x-text="isSubmitting ? 'Removing…' : 'Remove'">Remove</span>
                                    </x-ui.button>
                                </div>
                            </div>
                        </template>

                        {{-- Standard Row --}}
                        <template x-if="renamingAdditionalDocId !== item.id && confirmingDeleteAdditionalDocId !== item.id">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex min-w-0 flex-1 items-start gap-2.5">
                                    <input
                                        type="checkbox"
                                        class="mt-1 rounded border-slate-400"
                                        :value="item.id"
                                        x-model="selectedAdditionalDocumentIds"
                                        :disabled="isSubmitting"
                                        :aria-label="'Select ' + item.name + ' to remove'"
                                        @change="additionalDocumentRemovalError = ''"
                                    >
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-sm font-medium text-[var(--ui-ink-strong)]" x-text="item.name"></span>
                                            <span class="rounded bg-[var(--ui-surface-subtle)] px-1.5 py-0.5 text-[10.5px] font-medium text-[var(--ui-ink-muted)]" x-show="item.has_validity" x-cloak>Validity</span>
                                            <span class="rounded bg-[var(--ui-surface-subtle)] px-1.5 py-0.5 text-[10.5px] font-medium text-[var(--ui-ink-muted)]" x-show="item.has_document_number" x-cloak>Doc #</span>
                                        </div>
                                        <p class="mt-0.5 truncate text-xs text-[var(--ui-ink-subtle)]" x-show="item.file_name" x-text="item.file_name"></p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" class="dd-manage-row-btn"
                                        :aria-label="'Rename ' + item.name" :disabled="isSubmitting"
                                        @click="startRenameAdditionalDocument(item)">
                                        <x-icons.pencil width="13" height="13" aria-hidden="true" />
                                        <span>Rename</span>
                                    </button>
                                    <button type="button" class="dd-manage-row-btn is-danger"
                                        :aria-label="'Remove ' + item.name" :disabled="isSubmitting"
                                        @click="confirmingDeleteAdditionalDocId = item.id; additionalDocumentRemovalError = ''">
                                        <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                                        <span>Remove</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </li>
                </template>
            </ul>
        </div>
    </div>

    <x-slot:footer>
        <div class="mr-auto flex items-center gap-2">
            <x-ui.button type="button" variant="danger" size="sm"
                x-show="selectedAdditionalDocumentIds.length > 0" x-cloak
                x-bind:aria-busy="isSubmitting" x-bind:disabled="isSubmitting"
                @click="removeAdditionalDocumentIds([...selectedAdditionalDocumentIds])">
                <x-slot:icon><x-icons.trash-2 width="13" height="13" /></x-slot:icon>
                <span x-text="isSubmitting ? 'Removing…' : `Remove selected (${selectedAdditionalDocumentIds.length})`">Remove selected</span>
            </x-ui.button>
        </div>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSubmitting">Cancel</x-ui.button>
        <x-ui.button type="button" variant="primary" x-bind:disabled="isSubmitting" @click="saveAndCloseAdditionalDocumentDialog()">Save</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
