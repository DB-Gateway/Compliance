<x-ui.dialog
    id="ltoShowroomPhotosDialog"
    class="dd-manage-dialog"
    size="lg"
    variant="info"
    :dismissible="false"
    aria-labelledby="ltoShowroomPhotosDialog-title"
    aria-describedby="ltoShowroomPhotosDialog-description"
    @cancel="if (busy) $event.preventDefault(); else if (showroomLightboxIndex !== null) { $event.preventDefault(); closeShowroomLightbox(); } else { cancelShowroomModal(); }"
    @keydown.left.window="if (showroomLightboxIndex !== null) prevShowroomLightbox()"
    @keydown.right.window="if (showroomLightboxIndex !== null) nextShowroomLightbox()"
>
    <x-slot:icon>
        <x-icons.camera width="19" height="19" />
    </x-slot:icon>
    <x-slot:header>
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="ltoShowroomPhotosDialog-title" class="ui-dialog-title">Showroom with display units</h2>
                <span class="ui-badge ui-badge-sm shrink-0"
                    :class="showroomModalSavedRemainingCount >= 2 ? 'ui-badge-resolved' : (showroomModalTotalCount > 0 ? 'ui-badge-in-progress' : 'ui-badge-pending')">
                    <span class="ui-badge-dot" aria-hidden="true"></span>
                    <span x-text="showroomModalTotalCount + '/' + Math.max(2, showroomModalTotalCount)">0/2</span>
                </span>
            </div>
            <p id="ltoShowroomPhotosDialog-description" class="ui-dialog-description">
                JPG or PNG · max 10 MB each · up to 20 photos
            </p>
        </div>
    </x-slot:header>

    <input
        type="file"
        id="lto-showroom"
        x-ref="showroomPicker"
        name="attachments[]"
        accept=".jpg,.jpeg,.png"
        multiple
        class="sr-only"
        :disabled="busy || ({{ $locked }})"
        @change="stageShowroomFiles($event.target.files); $event.target.value = ''"
    >

    <div x-show="showroomModalError" x-cloak class="mb-3">
        <x-ui.validation-banner class="mt-0"><span x-text="showroomModalError"></span></x-ui.validation-banner>
    </div>

    {{-- Thumbnail Box Grid View --}}
    <div x-show="showroomLightboxIndex === null" class="grid gap-3">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            {{-- Saved photos --}}
            <template x-for="(photo, sIdx) in savedShowroomFiles" :key="'saved-' + photo.index + '-' + photo.url">
                <div class="group relative flex flex-col overflow-hidden rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] transition-colors"
                    :class="showroomModalRemovedIndices.includes(photo.index) ? 'opacity-50' : 'hover:border-[var(--ui-cobalt-600)]'">
                    <button type="button"
                        class="relative aspect-[4/3] w-full overflow-hidden bg-[var(--ui-surface-subtle)] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)]"
                        :aria-label="'View ' + photo.name"
                        @click="openShowroomLightboxByKey('saved-' + photo.index)">
                        <img :src="photo.url + (photo.url.includes('?') ? '&' : '?') + 'preview=1'"
                            :alt="photo.name"
                            class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.02]">
                    </button>
                    <div class="flex items-center justify-between gap-2 px-2.5 py-2">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-medium text-[var(--ui-ink-strong)]"
                                :class="{ 'line-through': showroomModalRemovedIndices.includes(photo.index) }"
                                :title="photo.name" x-text="photo.name"></p>
                            <p class="text-[11px] text-[var(--ui-ink-muted)]"
                                x-text="showroomModalRemovedIndices.includes(photo.index) ? 'Will be removed' : 'Saved'"></p>
                        </div>
                        <button type="button"
                            class="shrink-0 rounded px-1.5 py-0.5 text-[11px] font-medium transition-colors hover:bg-[var(--ui-surface-subtle)]"
                            :class="showroomModalRemovedIndices.includes(photo.index) ? 'text-[var(--ui-cobalt-700)]' : 'text-[var(--ui-crimson-600)]'"
                            x-show="!({{ $locked }})" x-cloak
                            :disabled="busy"
                            @click="showroomModalRemovedIndices.includes(photo.index) ? toggleShowroomSavedRemoval(photo.index) : requestRemoveShowroomSaved(photo)"
                            x-text="showroomModalRemovedIndices.includes(photo.index) ? 'Undo' : 'Remove'">
                        </button>
                    </div>
                </div>
            </template>

            {{-- Newly staged photos (not uploaded yet) --}}
            <template x-for="photo in showroomModalStaged" :key="photo.uid">
                <div class="group relative flex flex-col overflow-hidden rounded-lg border border-[var(--ui-cobalt-300,#93c5fd)] bg-[var(--ui-surface)]">
                    <button type="button"
                        class="relative aspect-[4/3] w-full overflow-hidden bg-[var(--ui-surface-subtle)] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)]"
                        :aria-label="'Preview ' + photo.name"
                        @click="openShowroomLightboxByKey('staged-' + photo.uid)">
                        <img :src="photo.objectUrl" :alt="photo.name" class="h-full w-full object-cover">
                    </button>
                    <button type="button"
                        class="absolute right-1.5 top-1.5 inline-flex h-6 w-6 items-center justify-center rounded-full bg-black/65 text-white transition-colors hover:bg-[var(--ui-crimson-600)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                        :aria-label="'Remove staged photo ' + photo.name"
                        title="Remove staged photo"
                        :disabled="busy"
                        @click="removeShowroomStaged(photo.uid)">
                        <x-icons.x width="13" height="13" />
                    </button>
                    <div class="min-w-0 px-2.5 py-2">
                        <p class="truncate text-xs font-medium text-[var(--ui-ink-strong)]" :title="photo.name" x-text="photo.name"></p>
                        <p class="text-[11px] font-medium text-[var(--ui-cobalt-700)]"
                            x-text="'Ready to upload' + (photo.sizeLabel ? ' · ' + photo.sizeLabel : '')"></p>
                    </div>
                </div>
            </template>

            {{-- + Add Photo box --}}
            <button type="button"
                x-show="!({{ $locked }}) && showroomModalTotalCount < 20" x-cloak
                :disabled="busy"
                @click="$refs.showroomPicker.click()"
                class="flex aspect-[4/3] flex-col items-center justify-center gap-1.5 rounded-lg border-2 border-dashed border-[var(--ui-border-strong)] bg-[var(--ui-surface-subtle)]/60 p-4 text-center text-[var(--ui-ink-muted)] transition-colors hover:border-[var(--ui-cobalt-600)] hover:bg-[var(--ui-cobalt-soft)]/30 hover:text-[var(--ui-cobalt-700)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)] disabled:cursor-not-allowed disabled:opacity-50">
                <span class="flex h-10 w-10 items-center justify-center rounded-full border border-[var(--ui-border)] bg-[var(--ui-surface)]">
                    <x-icons.plus width="22" height="22" aria-hidden="true" />
                </span>
                <span class="text-xs font-semibold text-[var(--ui-ink-strong)]">Add Photo</span>
                <span class="text-[11px]">JPG or PNG</span>
            </button>
        </div>

        <p x-show="showroomModalTotalCount === 0 && ({{ $locked }})" x-cloak
            class="rounded-lg border border-dashed border-[var(--ui-border)] px-4 py-8 text-center text-xs text-[var(--ui-ink-muted)]">
            No showroom photos uploaded yet. Click <strong>Edit</strong> to add photos.
        </p>
    </div>

    {{-- Built-in Photo Lightbox / Fullscreen Viewer --}}
    <div x-show="showroomLightboxIndex !== null" x-cloak class="grid gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-3 py-2">
            <div class="flex min-w-0 items-center gap-2">
                <x-ui.button type="button" variant="secondary" size="sm" @click="closeShowroomLightbox()">
                    Back to Photos
                </x-ui.button>
                <span class="truncate text-xs font-semibold text-[var(--ui-ink-strong)]"
                    x-text="activeShowroomLightboxItem?.name || ''"></span>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-xs tabular-nums text-[var(--ui-ink-muted)]"
                    x-text="showroomLightboxItems.length ? ((showroomLightboxIndex + 1) + ' of ' + showroomLightboxItems.length) : ''"></span>
                <x-ui.button type="button" variant="secondary" size="sm" @click="fullscreenShowroomLightbox()">
                    Fullscreen
                </x-ui.button>
                <a x-show="activeShowroomLightboxItem?.downloadUrl" x-cloak
                    :href="activeShowroomLightboxItem?.downloadUrl"
                    class="ui-btn ui-btn-secondary ui-btn-sm">
                    <x-icons.download width="14" height="14" aria-hidden="true" />
                    <span>Download</span>
                </a>
            </div>
        </div>

        <div x-ref="showroomLightboxStage"
            class="relative flex min-h-[300px] items-center justify-center overflow-hidden rounded-lg border border-[var(--ui-border)] bg-[#0b1220] px-14 py-4">
            <button type="button"
                x-show="showroomLightboxItems.length > 1"
                @click="prevShowroomLightbox()"
                aria-label="Previous photo"
                title="Previous photo"
                class="absolute left-3 top-1/2 z-10 -translate-y-1/2 inline-flex h-10 w-10 items-center justify-center rounded-full border border-white/25 bg-[#0f172a]/85 text-white shadow-md transition-colors hover:bg-[#0f172a] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                <x-icons.chevron-right width="20" height="20" class="rotate-180" aria-hidden="true" />
            </button>

            <template x-if="activeShowroomLightboxItem">
                <img :src="activeShowroomLightboxItem.src"
                    :alt="activeShowroomLightboxItem.name"
                    class="max-h-[55vh] max-w-full rounded object-contain">
            </template>

            <button type="button"
                x-show="showroomLightboxItems.length > 1"
                @click="nextShowroomLightbox()"
                aria-label="Next photo"
                title="Next photo"
                class="absolute right-3 top-1/2 z-10 -translate-y-1/2 inline-flex h-10 w-10 items-center justify-center rounded-full border border-white/25 bg-[#0f172a]/85 text-white shadow-md transition-colors hover:bg-[#0f172a] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                <x-icons.chevron-right width="20" height="20" aria-hidden="true" />
            </button>
        </div>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" size="sm"
            x-bind:disabled="busy"
            @click="cancelShowroomModal()">
            <span x-text="({{ $locked }}) ? 'Close' : 'Cancel'">Cancel</span>
        </x-ui.button>
        <x-ui.button type="button" variant="primary" size="sm"
            x-show="!({{ $locked }})" x-cloak
            x-bind:disabled="busy || !showroomModalDirty"
            @click="uploadShowroomPhotos($el.closest('form'))">
            <x-slot:icon>
                <span x-show="!showroomModalRemovedIndices.length"><x-icons.upload width="14" height="14" /></span>
                <span x-show="showroomModalRemovedIndices.length" x-cloak><x-icons.save width="14" height="14" /></span>
            </x-slot:icon>
            <span x-text="busy ? (showroomModalRemovedIndices.length ? 'Saving…' : 'Uploading…') : (showroomModalRemovedIndices.length ? 'Save Changes' : 'Upload Photos')">Upload Photos</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
