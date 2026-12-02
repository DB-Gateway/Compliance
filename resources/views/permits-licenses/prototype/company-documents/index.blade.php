@php
    $protoConfig = [
        'folders' => $folders,
        'referenceDate' => now('Asia/Manila')->toDateString(),
        'initialFilters' => $initialFilters,
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="ui-page-header-title">Company Documents</h1>
    </x-slot:topbar-header>

    <div
        class="pl-proto-page"
        x-data="plCompanyDocsIndex(@js($protoConfig))"
    >
        <section class="pl-fm-panel" aria-label="Company documents file manager">
            {{-- Breadcrumb & Controls Header --}}
            <div class="pl-fm-header">
                <div class="pl-fm-breadcrumb-bar">
                    <nav class="pl-fm-breadcrumbs" aria-label="Folder path">
                        <template x-if="activeCompanyKey">
                            <button
                                type="button"
                                class="pl-fm-back-btn"
                                aria-label="Back to parent folder"
                                @click="goBack()"
                            >
                                <x-icons.arrow-left width="15" height="15" />
                            </button>
                        </template>

                        <button
                            type="button"
                            class="pl-fm-crumb"
                            :class="{ 'is-current': !activeCompanyKey }"
                            :aria-current="!activeCompanyKey ? 'location' : false"
                            @click="goRoot()"
                        >
                            <x-icons.folder width="16" height="16" />
                            <span>Company Documents</span>
                        </button>

                        <template x-if="activeCompany">
                            <span class="pl-fm-crumb-sep" aria-hidden="true">/</span>
                        </template>

                        <template x-if="activeCompany">
                            <button
                                type="button"
                                class="pl-fm-crumb"
                                :class="{ 'is-current': !activeCategoryKey }"
                                :aria-current="!activeCategoryKey ? 'location' : false"
                                @click="activeCategoryKey = null"
                            >
                                <span x-text="activeCompany.name"></span>
                            </button>
                        </template>

                        <template x-if="activeCategory">
                            <span class="pl-fm-crumb-sep" aria-hidden="true">/</span>
                        </template>

                        <template x-if="activeCategory">
                            <span class="pl-fm-crumb is-current" aria-current="location" x-text="activeCategory.name"></span>
                        </template>
                    </nav>

                    @if ($readOnly)
                        <template x-if="activeCompany">
                            <a class="ui-link" :href="activeCompany.details_url">View document history</a>
                        </template>
                    @endif

                    <div class="pl-fm-view-toggle" role="group" aria-label="View options">
                        <button
                            type="button"
                            class="pl-fm-view-btn"
                            :class="{ 'is-active': viewMode === 'grid' }"
                            :aria-pressed="viewMode === 'grid'"
                            aria-label="Grid view"
                            title="Grid view"
                            @click="viewMode = 'grid'"
                        >
                            <x-icons.layout-grid width="15" height="15" />
                        </button>
                        <button
                            type="button"
                            class="pl-fm-view-btn"
                            :class="{ 'is-active': viewMode === 'list' }"
                            :aria-pressed="viewMode === 'list'"
                            aria-label="List view"
                            title="List view"
                            @click="viewMode = 'list'"
                        >
                            <x-icons.list width="15" height="15" />
                        </button>
                    </div>
                </div>

                <form @submit.prevent class="pl-fm-toolbar" aria-label="Search, filter, and sort company documents">
                    <div class="pl-fm-search-wrap">
                        <label for="pl-fm-search" class="sr-only">Search</label>
                        <span class="pl-fm-search-icon" aria-hidden="true">
                            <x-icons.search width="15" height="15" />
                        </span>
                        <x-ui.input
                            id="pl-fm-search"
                            type="search"
                            x-model="search"
                            x-bind:placeholder="activeCompany ? `Search folders or documents in ${activeCompany.code}...` : 'Search company folders or documents...'"
                            class="!pl-9"
                            x-bind:class="search.trim() !== '' ? 'ui-filter-control-active' : ''"
                        />
                    </div>

                    <div class="pl-fm-controls">
                        <div class="pl-fm-select-wrap">
                            <label for="pl-fm-expiry" class="sr-only">Filter by expiry status</label>
                            <x-ui.select
                                id="pl-fm-expiry"
                                x-model="expiryStatus"
                                x-bind:class="expiryStatus !== '' ? 'ui-filter-control-active' : ''"
                            >
                                <option value="">Expiry: All</option>
                                <option value="expired">Expired</option>
                                <option value="expiring_soon">Expiring Soon</option>
                                <option value="valid">Valid</option>
                                <option value="no_expiry">No Expiry</option>
                            </x-ui.select>
                        </div>

                        <div class="pl-fm-select-wrap" x-show="!activeCategoryKey">
                            <label for="pl-fm-category" class="sr-only">Filter by document category</label>
                            <x-ui.select
                                id="pl-fm-category"
                                x-model="category"
                                x-bind:class="category !== '' ? 'ui-filter-control-active' : ''"
                            >
                                <option value="">Category: All</option>
                                <option value="corporate">Corporate Documents</option>
                                <option value="business_local">Business &amp; Local Permits</option>
                                <option value="dti_insurance">DTI &amp; Insurance</option>
                                <option value="bir_denr">BIR &amp; DENR</option>
                            </x-ui.select>
                        </div>


                        <div class="pl-fm-select-wrap">
                            <label for="pl-fm-sort" class="sr-only">Sort items</label>
                            <x-ui.select id="pl-fm-sort" x-model="sortBy">
                                <option value="name_asc">Sort: Name (A–Z)</option>
                                <option value="name_desc">Sort: Name (Z–A)</option>
                                <option value="urgency">Sort: Expiry Urgency</option>
                                <option value="expiry_asc">Sort: Nearest Expiry</option>
                                <option value="updated_desc">Sort: Recently Updated</option>
                            </x-ui.select>
                        </div>

                        <template x-if="hasActiveFilters">
                            <x-ui.button type="button" variant="secondary" size="sm" @click="resetFilters()">
                                Reset
                            </x-ui.button>
                        </template>
                    </div>
                </form>
            </div>

            {{-- File Manager Content Area --}}
            <div class="pl-fm-body">
                {{-- LEVEL 1: Root Company Folders --}}
                <template x-if="!activeCompanyKey">
                    <div>
                        <div
                            x-show="filteredCompanyFolders.length > 0"
                            :class="viewMode === 'grid' ? 'pl-fm-folder-grid' : 'pl-fm-folder-list'"
                            role="list"
                            aria-label="Company folders"
                        >
                            <template x-for="company in filteredCompanyFolders" :key="company.key">
                                <button
                                    type="button"
                                    role="listitem"
                                    :class="viewMode === 'grid' ? 'pl-fm-folder-tile' : 'pl-fm-folder-row'"
                                    @click="openCompany(company.key)"
                                >
                                    <span class="pl-fm-folder-icon" aria-hidden="true">
                                        <x-icons.folder width="36" height="36" />
                                    </span>
                                    <span class="pl-fm-folder-name" x-text="company.name"></span>
                                </button>
                            </template>
                        </div>

                        <div x-show="filteredCompanyFolders.length === 0" x-cloak class="pl-fm-empty">
                            <p class="pl-fm-empty-title">No company folders match your current search or filters.</p>
                            <x-ui.button type="button" variant="secondary" size="sm" @click="resetFilters()">
                                Reset Filters
                            </x-ui.button>
                        </div>
                    </div>
                </template>

                {{-- LEVEL 2 & 3: Inside Company Folder (Document Category Folders + Listed Documents) --}}
                <template x-if="activeCompanyKey && activeCompany">
                    <div class="pl-fm-sections">
                        {{-- Category Subfolders (only shown at company root level) --}}
                        <div x-show="!activeCategoryKey && visibleCategoryFolders.length > 0">
                            <h2 class="pl-fm-section-label">Folders</h2>
                            <div
                                :class="viewMode === 'grid' ? 'pl-fm-subfolder-grid' : 'pl-fm-subfolder-strip'"
                                role="list"
                                aria-label="Document category folders"
                            >
                                <template x-for="cat in visibleCategoryFolders" :key="cat.key">
                                    <button
                                        type="button"
                                        role="listitem"
                                        class="pl-fm-subfolder-tile"
                                        @click="openCategory(cat.key)"
                                    >
                                        <span class="pl-fm-subfolder-icon" aria-hidden="true">
                                            <x-icons.folder width="20" height="20" />
                                        </span>
                                        <span class="pl-fm-subfolder-name" x-text="cat.name"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        @if ($showCompletedDealers)
                            <section x-show="visibleDealerFolders.length > 0" aria-labelledby="completed-dealer-folders-label">
                                <h2 id="completed-dealer-folders-label" class="pl-fm-section-label">Completed Dealers</h2>
                                <ul class="pl-fm-subfolder-grid">
                                    <template x-for="dealer in visibleDealerFolders" :key="dealer.key">
                                        <li class="min-w-0">
                                            <a :href="dealer.url" class="pl-fm-subfolder-tile h-full">
                                                <span class="pl-fm-subfolder-icon" aria-hidden="true">
                                                    <x-icons.folder width="20" height="20" />
                                                </span>
                                                <span class="min-w-0">
                                                    <span class="pl-fm-subfolder-name block break-words" x-text="dealer.name"></span>
                                                    <span class="block text-xs text-[var(--ui-ink-muted)]" x-text="dealer.reference"></span>
                                                </span>
                                            </a>
                                        </li>
                                    </template>
                                </ul>
                            </section>
                        @endif

                        {{-- Listed License Team Documents (Badges appear strictly per permit / document / file) --}}
                        <div>
                            <h2 class="pl-fm-section-label">Documents</h2>

                            {{-- List View Table --}}
                            <div x-show="viewMode === 'list' && visibleFiles.length > 0" class="pl-fm-table-wrap">
                                <table class="pl-fm-table">
                                    <caption class="sr-only">Company permits and license documents</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Document</th>
                                            <th scope="col">Category</th>
                                            <th scope="col">Expiry Date</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" class="text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="file in visibleFiles" :key="file.id">
                                            <tr :class="{ 'cursor-pointer': file.available }" @click="previewFile(file)">
                                                <td data-label="Document">
                                                    <div class="pl-fm-file-cell">
                                                        <span class="pl-fm-file-icon" aria-hidden="true">
                                                            <x-icons.file-text width="17" height="17" />
                                                        </span>
                                                        <div class="min-w-0">
                                                            <div class="pl-fm-file-title" x-text="file.title"></div>
                                                            <div class="pl-fm-file-name" x-text="file.available ? file.file_name : file.file_name + ' (file unavailable)'"></div>
                                                        </div>
                                                    </div>
                                                </td>

                                                <td data-label="Category" class="text-[var(--ui-ink-muted)]">
                                                    <span x-text="file.category_label"></span>
                                                </td>

                                                <td data-label="Expiry Date" class="whitespace-nowrap pl-proto-num text-[var(--ui-ink)]">
                                                    <span x-text="formatDate(file.expiry_date)"></span>
                                                </td>

                                                <td data-label="Status" class="whitespace-nowrap">
                                                    <span
                                                        class="ui-badge ui-badge-sm pl-proto-num whitespace-nowrap"
                                                        :class="{
                                                            'ui-badge-denied': file.validity.code === 'expired',
                                                            'ui-badge-in-progress': file.validity.code === 'expiring_soon',
                                                            'ui-badge-resolved': file.validity.code === 'valid',
                                                            'ui-badge-cancelled': file.validity.code === 'no_expiry' || file.validity.code === 'not_recorded',
                                                        }"
                                                    >
                                                        <span class="ui-badge-dot" aria-hidden="true"></span>
                                                        <span x-text="file.validity.badgeLabel"></span>
                                                    </span>
                                                </td>

                                                <td data-label="Actions" class="text-right whitespace-nowrap">
                                                    <div class="pl-fm-row-actions">
                                                        <button
                                                            type="button"
                                                            class="pl-fm-icon-action" :disabled="!file.available"
                                                            :aria-label="`Preview ${file.title}`"
                                                            aria-haspopup="dialog"
                                                            title="Preview"
                                                            @click.stop="previewFile(file)"
                                                        >
                                                            <x-icons.eye width="15" height="15" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="pl-fm-icon-action" :disabled="!file.available"
                                                            :aria-label="`Download ${file.title}`"
                                                            title="Download"
                                                            @click.stop="downloadFile(file)"
                                                        >
                                                            <x-icons.download width="15" height="15" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>

                            {{-- Grid View Cards --}}
                            <div
                                x-show="viewMode === 'grid' && visibleFiles.length > 0"
                                class="pl-fm-file-grid"
                                role="list"
                                aria-label="Company documents grid"
                            >
                                <template x-for="file in visibleFiles" :key="`grid-${file.id}`">
                                    <article class="pl-fm-file-card" role="listitem" :class="{ 'cursor-pointer': file.available }" @click="previewFile(file)">
                                        <div class="pl-fm-file-card-top">
                                            <span class="pl-fm-file-icon" aria-hidden="true">
                                                <x-icons.file-text width="18" height="18" />
                                            </span>
                                            <span
                                                class="ui-badge ui-badge-sm pl-proto-num whitespace-nowrap"
                                                :class="{
                                                    'ui-badge-denied': file.validity.code === 'expired',
                                                    'ui-badge-in-progress': file.validity.code === 'expiring_soon',
                                                    'ui-badge-resolved': file.validity.code === 'valid',
                                                    'ui-badge-cancelled': file.validity.code === 'no_expiry' || file.validity.code === 'not_recorded',
                                                }"
                                            >
                                                <span class="ui-badge-dot" aria-hidden="true"></span>
                                                <span x-text="file.validity.badgeLabel"></span>
                                            </span>
                                        </div>

                                        <div class="min-w-0">
                                            <h3 class="pl-fm-file-title" x-text="file.title"></h3>
                                            <div class="pl-fm-file-name mt-0.5" x-text="file.available ? file.file_name : file.file_name + ' (file unavailable)'"></div>
                                        </div>

                                        <div class="pl-fm-file-card-footer">
                                            <span class="pl-fm-file-meta pl-proto-num" x-text="file.expiry_date ? `Expiry: ${formatDate(file.expiry_date)}` : file.category_label"></span>
                                            <div class="pl-fm-row-actions">
                                                <button
                                                    type="button"
                                                    class="pl-fm-icon-action" :disabled="!file.available"
                                                    :aria-label="`Preview ${file.title}`"
                                                    aria-haspopup="dialog"
                                                    title="Preview"
                                                    @click.stop="previewFile(file)"
                                                >
                                                    <x-icons.eye width="15" height="15" />
                                                </button>
                                                <button
                                                    type="button"
                                                    class="pl-fm-icon-action" :disabled="!file.available"
                                                    :aria-label="`Download ${file.title}`"
                                                    title="Download"
                                                    @click.stop="downloadFile(file)"
                                                >
                                                    <x-icons.download width="15" height="15" />
                                                </button>
                                            </div>
                                        </div>
                                    </article>
                                </template>
                            </div>

                            <div x-show="visibleFiles.length === 0" x-cloak class="pl-fm-empty">
                                <p class="pl-fm-empty-title">No documents match your current search or filters.</p>
                                <x-ui.button type="button" variant="secondary" size="sm" @click="resetFilters()">
                                    Reset Filters
                                </x-ui.button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </section>
    </div>
    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
