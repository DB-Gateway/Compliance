<ul class="pl-rail-dnd-documents dd-rail-corporate-docs">
    <template x-for="doc in corporateDocumentsList" :key="doc.type">
        <li class="pl-checklist-row" :data-corporate-doc="doc.type"
            :class="{ 'cursor-pointer': doc.available }"
            @click="if (doc.available) openCorporateDocPreview(doc)">
            <div class="pl-checklist-label">
                <span class="dd-corporate-doc-icon-wrap inline-grid w-4 shrink-0 place-items-center" aria-hidden="true">
                    <span class="dd-repo-check" :class="{ 'is-pending': !doc.available }">
                        <x-icons.clock width="13" height="13" x-show="!doc.available" />
                        <x-icons.circle-check width="13" height="13" x-show="doc.available" x-cloak />
                    </span>
                </span>
                <span x-show="!doc.available" class="min-w-0 break-words">
                    <span x-text="doc.title"></span>
                </span>
                <button type="button" x-show="doc.available" x-cloak
                    class="min-w-0 break-words text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
                    @click.stop="openCorporateDocPreview(doc)" :aria-label="'Preview ' + doc.title" x-text="doc.title"></button>
            </div>
            <span class="dd-corporate-doc-status text-xs text-[var(--ui-ink-muted)]" x-show="!doc.available">Pending</span>
            <a class="dd-view-pdf-btn" x-show="doc.available" x-cloak
                :href="doc.download_url" @click.stop :aria-label="'Download ' + doc.title">
                <x-icons.download width="11" height="11" class="text-[var(--ui-crimson-600)]" aria-hidden="true" />
                <span x-text="doc.file_name?.toLowerCase().endsWith('.pdf') ? 'PDF' : 'Download'"></span>
            </a>
        </li>
    </template>
</ul>
