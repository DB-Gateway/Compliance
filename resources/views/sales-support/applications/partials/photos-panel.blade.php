<x-ui.panel
    variant="dossier"
    id="section-photos"
    class="dd-section-panel"
    x-bind:class="sectionPanelClasses('photos')"
    @focusin="activeLifecycleStep = 'photos'"
    title="Photos"
    title-id="photos-heading"
>
    <x-slot:icon>
        <x-icons.camera width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span class="ui-badge ui-badge-sm" :class="stepBadgeClass(photosStepStatus)">
            <span class="ui-badge-dot" aria-hidden="true"></span>
            <span x-text="photoCategoriesCompletedCount === 4 ? 'Completed' : (photoCategoriesCompletedCount > 0 || showroomSavedCount > 0 ? photoCategoriesCompletedCount + '/4' : 'Pending')">Pending</span>
        </span>
    </x-slot:actions>

    <form
        class="pl-permit-form"
        :class="{ 'is-readonly': !photosEditing }"
        @submit.prevent="savePhotos()"
    >
        <div class="dd-parts-stack">
            {{-- Photo Section 1: Showroom Display Angles (multi-angle section) --}}
            <section class="pl-permit-subpart" id="lto-photo-showroom" aria-label="Showroom Display Angles">
                <div class="pl-permit-subpart-head">
                    <div class="min-w-0">
                        <h3 class="pl-permit-subpart-title">Showroom Display Angles</h3>
                        <p class="m-0 mt-0.5 text-xs text-[var(--ui-ink-muted)]">Different angles with display units (min. 2 photos)</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="showroomSectionComplete ? 'ui-badge-resolved' : (showroomUploadedCount > 0 ? 'ui-badge-in-progress' : 'ui-badge-cancelled')"
                        >
                            <span class="ui-badge-dot" aria-hidden="true"></span>
                            <span x-text="showroomSectionComplete ? showroomSavedCount + ' Saved' : (showroomUploadedCount + '/2')">0/2</span>
                        </span>
                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            x-show="photosEditing && showroomAngles.length < 6"
                            @click="addShowroomAngle()"
                        >
                            <x-slot:icon><x-icons.plus width="13" height="13" /></x-slot:icon>
                            Add Angle
                        </x-ui.button>
                    </div>
                </div>

                <div class="grid gap-3">
                    <template x-for="(angle, index) in showroomAngles" :key="angle.id">
                        <div class="grid gap-1.5" x-show="photosEditing || Boolean(angle.file)">
                            <div class="flex items-center justify-end" x-show="photosEditing && index >= 2" x-cloak>
                                <button
                                    type="button"
                                    class="dd-inline-action-link text-xs text-[var(--ui-crimson-600)]"
                                    @click="removeShowroomAngle(index)"
                                >
                                    <x-icons.trash-2 width="13" height="13" />
                                    <span>Remove</span>
                                </button>
                            </div>

                            <div class="ui-field dd-replaceable-upload">
                                <label
                                    class="dd-dropzone"
                                    :for="'lto-photo-' + angle.id"
                                    x-show="!angle.file && photosEditing"
                                >
                                    <input
                                        type="file"
                                        :id="'lto-photo-' + angle.id"
                                        :name="'showroom_photos[' + angle.id + ']'"
                                        class="dd-dropzone-input"
                                        accept=".jpg,.jpeg,.png,.webp"
                                        @change="if ($event.target.files.length) { registerLocalFile('lto-photo-' + angle.id, $event.target.files[0]); angle.file = $event.target.files[0].name; }"
                                    >
                                    <span class="dd-dropzone-icon" aria-hidden="true">
                                        <x-icons.camera width="20" height="20" />
                                    </span>
                                    <span class="dd-dropzone-title" x-text="'Upload ' + angle.label"></span>
                                    <span class="dd-dropzone-sub">JPG or PNG · max 10 MB</span>
                                </label>

                                <div class="dd-dropzone-file-row is-compact dd-attached-file" x-show="Boolean(angle.file)" x-cloak>
                                    <button
                                        type="button"
                                        class="dd-dropzone-file-trigger"
                                        :aria-label="'Preview ' + angle.file"
                                        @click="previewLocalFile('lto-photo-' + angle.id, angle.label, angle.file)"
                                    >
                                        <span class="dd-dropzone-icon" aria-hidden="true">
                                            <x-icons.camera width="20" height="20" />
                                        </span>
                                        <span class="dd-dropzone-title" x-text="angle.label"></span>
                                        <span class="dd-dropzone-sub dd-dropzone-filename" x-text="angle.file" :title="angle.file"></span>
                                    </button>
                                    <button
                                        type="button"
                                        class="dd-inline-action-link"
                                        :aria-label="'Replace ' + angle.label"
                                        @click="document.getElementById('lto-photo-' + angle.id)?.click()"
                                    >
                                        <x-icons.upload width="16" height="16" />
                                        Replace
                                    </button>
                                    <button
                                        type="button"
                                        class="dd-dropzone-remove"
                                        :aria-label="'Remove photo for ' + angle.label"
                                        @click="clearLocalPreview('lto-photo-' + angle.id); angle.file = ''; const el = document.getElementById('lto-photo-' + angle.id); if (el) el.value = '';"
                                    >
                                        <x-icons.x width="16" height="16" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div
                        class="dd-dropzone-file-row is-compact"
                        x-show="!photosEditing && showroomUploadedCount === 0"
                        x-cloak
                    >
                        <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                            <x-icons.camera width="15" height="15" />
                            <span>Not uploaded</span>
                        </span>
                    </div>
                </div>
            </section>

            {{-- Photo Sections 2–4: Tarpaulin, Glass Door, Facade --}}
            @foreach ($requiredPhotos as $photo)
                @php
                    $inputId = 'lto-photo-input-'.$photo['key'];
                    $model = "fixedPhotos.{$photo['key']}";
                @endphp
                <section class="pl-permit-subpart" id="lto-photo-{{ $photo['key'] }}" aria-label="{{ $photo['label'] }}">
                    <div class="pl-permit-subpart-head">
                        <h3 class="pl-permit-subpart-title">{{ $photo['label'] }}</h3>
                        <span
                            class="ui-badge ui-badge-sm"
                            :class="isFixedPhotoComplete('{{ $photo['key'] }}') ? 'ui-badge-resolved' : ({{ $model }} ? 'ui-badge-in-progress' : 'ui-badge-cancelled')"
                        >
                            <span class="ui-badge-dot" aria-hidden="true"></span>
                            <span x-text="isFixedPhotoComplete('{{ $photo['key'] }}') ? 'Saved' : ({{ $model }} ? 'Unsaved' : 'Pending')">Pending</span>
                        </span>
                    </div>

                    <div x-show="photosEditing || Boolean({{ $model }})">
                        <x-ui.file-dropzone
                            replaceable
                            :id="$inputId"
                            :name="'site_photos['.$photo['key'].']'"
                            :title="'Upload '.$photo['label']"
                            :subtitle="$photo['hint']"
                            :model="$model"
                            accept=".jpg,.jpeg,.png,.webp"
                            formats="JPG or PNG"
                            :full="false"
                            :on-preview="'previewLocalFile('.\Illuminate\Support\Js::from($inputId).', '.\Illuminate\Support\Js::from($photo['label']).', '.$model.')'"
                            :on-change="'if ($event.target.files.length) { registerLocalFile('.\Illuminate\Support\Js::from($inputId).', $event.target.files[0]); '.$model.' = $event.target.files[0].name; }'"
                            :on-remove="'clearLocalPreview('.\Illuminate\Support\Js::from($inputId).'); '.$model.' = \'\'; const el = document.getElementById('.\Illuminate\Support\Js::from($inputId).'); if (el) el.value = \'\';'"
                        >
                            <x-slot:icon><x-icons.camera width="20" height="20" /></x-slot:icon>
                        </x-ui.file-dropzone>
                    </div>

                    <div
                        class="dd-dropzone-file-row is-compact"
                        x-show="!photosEditing && !Boolean({{ $model }})"
                        x-cloak
                    >
                        <span class="flex min-w-0 items-center gap-2 text-xs text-[var(--ui-ink-subtle)]">
                            <x-icons.camera width="15" height="15" />
                            <span>Not uploaded</span>
                        </span>
                    </div>
                </section>
            @endforeach
        </div>

        <div class="pl-permit-actions-row ui-sticky-section-actions mt-4">
            <span class="text-xs text-[var(--ui-ink-muted)]" x-show="photosEditing">
                <strong class="font-semibold tabular-nums text-[var(--ui-ink-strong)]" x-text="showroomUploadedCount + fixedPhotosUploadedCount">0</strong> attached
            </span>

            <div class="pl-permit-actions-end">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="md"
                    x-show="!photosEditing"
                    x-cloak
                    @click="editPhotos()"
                >
                    <x-slot:icon><x-icons.pencil width="15" height="15" /></x-slot:icon>
                    Edit
                </x-ui.button>

                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    x-show="photosEditing && photosSaved"
                    x-cloak
                    @click="cancelPhotos()"
                >
                    Cancel
                </x-ui.button>

                <x-ui.button
                    type="submit"
                    variant="primary"
                    size="sm"
                    x-show="photosEditing"
                >
                    <span x-text="photosSaved ? 'Save Changes' : 'Save & Upload'">Save &amp; Upload</span>
                </x-ui.button>
            </div>
        </div>
    </form>
</x-ui.panel>
