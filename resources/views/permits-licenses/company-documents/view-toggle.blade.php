<div class="pl-fm-view-toggle" role="group" aria-label="View options">
    <button
        type="button"
        class="pl-fm-view-btn"
        :class="{ 'is-active': viewMode === 'grid' }"
        :aria-pressed="viewMode === 'grid'"
        aria-label="Grid view"
        title="Grid view"
        @click="setView('grid')"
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
        @click="setView('list')"
    >
        <x-icons.list width="15" height="15" />
    </button>
</div>
