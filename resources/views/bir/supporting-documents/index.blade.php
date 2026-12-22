<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        @fragment('filter-bir')
        <div data-filter-region="bir-supporting-documents-list" class="grid min-w-0 gap-4">
            <x-ui.panel>
                <x-ui.filter-toolbar
                    :action="route('bir.supporting-documents.index')"
                    :reset-url="route('bir.supporting-documents.index')"
                    submit-label="Apply Filters"
                    aria-label="Filter DND documents"
                    class="!flex-wrap lg:[&>.ui-field]:!basis-36"
                >
                    <x-ui.filter-search
                        id="bir-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Reference or name"
                    />

                    <x-ui.filter-select
                        id="bir-filter-company"
                        name="company"
                        label="Company"
                        all-label="All companies"
                        :options="$companyOptions"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                        icon="building-2"
                    />

                    <x-ui.filter-select
                        id="bir-filter-status"
                        name="status"
                        label="Status"
                        all-label="All statuses"
                        :options="$statusOptions"
                        :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''"
                        icon="filter"
                    />

                    <x-ui.filter-select
                        id="bir-filter-region"
                        name="region"
                        label="Region"
                        all-label="All regions"
                        :options="$regionOptions"
                        :value="$filters['region']"
                        :highlighted="$filters['region'] !== ''"
                        icon="map-pin"
                    />
                </x-ui.filter-toolbar>
            </x-ui.panel>

            <x-ui.table caption="DND supporting documents by dealer" class="dd-entries-table">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                            Showing {{ number_format($entries->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('entry', $totalCount) }}
                        </p>
                    </div>
                </x-slot:toolbar>

                @include('bir.supporting-documents.rows')

                @if ($entries->isEmpty())
                    <x-slot:empty>
                        <div class="dd-empty-state">
                            @if ($totalCount === 0)
                                <p class="dd-empty-title">No dealers have been created in Dealer Development yet.</p>
                            @else
                                <p class="dd-empty-title">No supporting document records match your current filters.</p>
                                <div class="dd-empty-actions">
                                    <x-ui.button :href="route('bir.supporting-documents.index')" variant="secondary" size="sm">
                                        Reset Filters
                                    </x-ui.button>
                                </div>
                            @endif
                        </div>
                    </x-slot:empty>
                @endif
                @if ($entries->hasPages())
                    <x-slot:pagination>{{ $entries->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </div>
        @endfragment
    </div>
</x-app-layout>
