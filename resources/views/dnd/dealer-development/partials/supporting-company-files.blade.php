<section class="dd-part" aria-labelledby="part-d-other-documents">
    <div class="dd-part-head">
        <h3 id="part-d-other-documents" class="dd-part-title scroll-mt-32">Part D. Other Documents</h3>
    </div>

    @if ($readOnlyDnd && isset($supportingCorporateDocs) && isset($site))
        @php
            $lackingSupportingKeys = $lackingSupportingDocKeys ?? [];
            $lackingSupportingLabels = collect($supportingCorporateDocs)
                ->whereIn('key', $lackingSupportingKeys)
                ->pluck('label')
                ->values()
                ->all();
            $pickedDefaults = collect($supportingCorporateDocs)
                ->mapWithKeys(fn (array $doc): array => [$doc['key'] => ''])
                ->all();
            $supportingUploadUrl = $supportingUploadAction ?? route('permits-licenses.sites.supporting-documents.store', $site);
            $supportingButtonLabel = $supportingSubmitLabel ?? 'Upload Selected Documents';
        @endphp
        <div
            id="supporting-other-docs-upload"
            tabindex="-1"
            class="dd-part-box"
            x-data="{
                picked: @js($pickedDefaults),
                lackingPulse: @js($lackingSupportingKeys),
                lackingToastOpen: @js($lackingSupportingLabels !== []),
                init() {
                    if (this.lackingPulse.length) {
                        this.$nextTick(() => {
                            const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                            this.$el.scrollIntoView({
                                behavior: prefersReduced ? 'auto' : 'smooth',
                                block: 'center',
                            });
                            this.$el.focus({ preventScroll: true });
                        });
                        setTimeout(() => {
                            this.lackingPulse = [];
                            this.lackingToastOpen = false;
                        }, 3000);
                    }
                },
                get hasPicked() {
                    return Object.values(this.picked).some(Boolean);
                }
            }"
        >
            @if ($supportingUploadErrors->any())
                <x-ui.alert variant="error" title="Please fix the following" :messages="$supportingUploadErrors->all()" class="mb-3" />
            @endif

            @if ($lackingSupportingLabels !== [])
                <div
                    class="pl-part-toast"
                    role="status"
                    aria-live="polite"
                    x-show="lackingToastOpen && lackingPulse.length > 0"
                    x-transition.opacity.duration.200ms
                >
                    <div class="pl-part-toast-main">
                        <span class="pl-part-toast-icon" aria-hidden="true">
                            <x-icons.triangle-alert width="15" height="15" />
                        </span>
                        <span class="pl-part-toast-text">
                            <strong>Lacking {{ \Illuminate\Support\Str::plural('document', count($lackingSupportingLabels)) }}:</strong>
                            {{ implode(', ', $lackingSupportingLabels) }}. Upload the highlighted {{ \Illuminate\Support\Str::plural('field', count($lackingSupportingLabels)) }} below.
                        </span>
                    </div>
                    <button
                        type="button"
                        class="pl-part-toast-close"
                        aria-label="Dismiss lacking documents notice"
                        @click="lackingToastOpen = false"
                    >
                        <x-icons.x width="13" height="13" />
                    </button>
                </div>
            @endif

            <form
                method="POST"
                action="{{ $supportingUploadUrl }}"
                enctype="multipart/form-data"
                class="grid gap-4"
            >
                @csrf
                <div class="{{ count($supportingCorporateDocs) === 1 ? 'grid gap-3' : 'dd-lease-doc-grid' }}">
                    @foreach ($supportingCorporateDocs as $corpDoc)
                        @php
                            $inputId = 'supporting_corp_'.$corpDoc['key'];
                            $isLackingCorp = in_array($corpDoc['key'], $lackingSupportingKeys, true);
                        @endphp
                        <div class="grid grid-cols-1 content-between gap-3 rounded-lg border border-[var(--ui-border)] bg-white p-3.5">
                            <div class="grid gap-1.5">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="text-sm font-bold text-[var(--ui-ink-strong)]">{{ $corpDoc['label'] }}</span>
                                    <x-ui.badge :variant="$corpDoc['available'] ? 'resolved' : 'pending'" size="sm">
                                        {{ $corpDoc['available'] ? 'On File · v'.$corpDoc['version'] : 'Pending' }}
                                    </x-ui.badge>
                                </div>

                                @if ($corpDoc['available'])
                                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] px-2.5 py-2 text-xs">
                                        <span class="min-w-0 truncate font-medium text-[var(--ui-ink)]" title="{{ $corpDoc['file_name'] }}">
                                            {{ $corpDoc['file_name'] }}
                                        </span>
                                        <div class="flex shrink-0 items-center gap-2">
                                            <button
                                                type="button"
                                                class="dd-inline-action-link"
                                                @click="$dispatch('company-document-preview', @js([
                                                    'title' => $corpDoc['label'].' — '.($site->company?->legal_name ?? ''),
                                                    'file_name' => $corpDoc['file_name'],
                                                    'preview_url' => $corpDoc['preview_url'],
                                                    'download_url' => $corpDoc['download_url'],
                                                ]))"
                                            >
                                                Preview
                                            </button>
                                            <a class="dd-inline-action-link" href="{{ $corpDoc['download_url'] }}" aria-label="Download {{ $corpDoc['label'] }}" title="Download">
                                                <x-icons.download width="16" height="16" aria-hidden="true" />
                                            </a>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            @if ($site->company?->is_active)
                                <div
                                    @if ($isLackingCorp) data-lacking-upload="{{ $corpDoc['key'] }}" @endif
                                    :class="{ 'pl-lacking-upload': lackingPulse.includes('{{ $corpDoc['key'] }}') && !picked.{{ $corpDoc['key'] }} }"
                                >
                                    <x-ui.file-dropzone
                                        :id="$inputId"
                                        :name="'files['.$corpDoc['key'].']'"
                                        :title="$corpDoc['available'] ? 'Replace '.$corpDoc['label'] : 'Upload '.$corpDoc['label']"
                                        :model="'picked.'.$corpDoc['key']"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        formats="PDF, JPG or PNG up to 10 MB"
                                        :full="false"
                                        :compact="true"
                                        :preview="false"
                                        :on-change="'if ($event.target.files.length) { picked.'.$corpDoc['key'].' = $event.target.files[0].name; }'"
                                        :on-remove="'picked.'.$corpDoc['key'].' = \'\'; const el = document.getElementById(\''.$inputId.'\'); if (el) el.value = \'\';'"
                                    >
                                        <x-slot:icon>
                                            <x-icons.file-text width="20" height="20" />
                                        </x-slot:icon>
                                    </x-ui.file-dropzone>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($site->company?->is_active)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--ui-divider)] pt-3">
                        <p class="text-left text-xs text-[var(--ui-ink-muted)]">
                            Note: <em>Upload only documents for {{ $site->company->legal_name }}.</em>
                        </p>
                        <x-ui.button type="submit" variant="primary" size="sm" x-bind:disabled="!hasPicked">
                            <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                            {{ $supportingButtonLabel }}
                        </x-ui.button>
                    </div>
                @endif
            </form>
        </div>
    @else
        <div class="dd-repo-list" role="list" aria-label="Required corporate documents">
            <template x-for="doc in corporateDocumentsList" :key="doc.id">
                <div class="dd-repo-row" role="listitem">
                    <div class="dd-repo-row-main">
                        <span
                            class="dd-repo-check"
                            :class="{ 'is-pending': !doc.available }"
                            aria-hidden="true"
                        >
                            <span x-show="doc.available" x-cloak class="inline-flex"><x-icons.circle-check width="15" height="15" /></span>
                            <span x-show="!doc.available" class="inline-flex"><x-icons.clock width="15" height="15" /></span>
                        </span>
                        <div style="min-width: 0;">
                            <span class="dd-repo-title" x-text="doc.title"></span>
                            <span class="dd-repo-sub" x-text="doc.subtitle"></span>
                        </div>
                    </div>

                    <div class="dd-repo-row-actions" x-show="doc.available" x-cloak>
                        <x-ui.badge variant="resolved" size="sm">On File</x-ui.badge>
                        <button
                            type="button"
                            class="dd-view-pdf-btn dd-repo-row-preview"
                            @click="openCorporateDocPreview(doc)"
                            :aria-label="'View ' + doc.title"
                        >
                            <x-icons.eye width="13" height="13" class="text-[var(--ui-crimson-600)]" />
                            <span>View</span>
                        </button>
                        <a class="dd-view-pdf-btn dd-repo-row-download" :href="doc.download_url" :aria-label="'Download ' + doc.title" title="Download">
                            <x-icons.download width="13" height="13" class="text-[var(--ui-crimson-600)]" />
                        </a>
                    </div>
                </div>
            </template>
        </div>
    @endif

    @include('dnd.dealer-development.partials.corporate-dispatch')
</section>
