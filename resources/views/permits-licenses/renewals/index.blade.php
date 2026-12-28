<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Permits Directory</h1>
    </x-slot:topbar-header>

    @fragment('filter-permits-renewals-list')
    <div data-filter-region="permits-renewals-list" class="grid gap-5">
        <x-ui.panel>
            <x-ui.filter-toolbar
                :action="route('permits-licenses.renewals.index')"
                :reset-url="route('permits-licenses.renewals.index')"
                submit-label="Apply"
                aria-label="Filter renewals"
                class="!flex-nowrap"
            >
                <x-ui.sort-inputs :sort="$sort" />
                <x-ui.filter-search
                    id="dr-filter-search"
                    label="Search"
                    :value="$filters['search']"
                    icon="search"
                    :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                    placeholder="Dealer, permit, or number"
                />

                <x-ui.filter-select id="dr-filter-dealer" name="dealer" label="Dealer"
                    all-label="All dealers" :options="$dealerOptions" :value="$filters['dealer']"
                    :highlighted="$filters['dealer'] !== ''" />

                <x-ui.filter-select
                    id="dr-filter-type"
                    name="permit_type"
                    label="Document"
                    all-label="All documents"
                    :options="$permitTypeOptions"
                    :value="$filters['permit_type']"
                    :highlighted="$filters['permit_type'] !== ''"
                    icon="file-text"
                />

                <x-ui.filter-select
                    id="dr-filter-window"
                    name="window"
                    label="Status"
                    all-label="All statuses"
                    :options="$windowOptions"
                    :value="$filters['window']"
                    :highlighted="$filters['window'] !== ''"
                    icon="clock"
                />
                <x-ui.filter-select id="dr-filter-document-request" name="document_request" label="Documents to Submit or Receive"
                    all-label="Any status" :options="$requestOptions" :value="$filters['document_request']"
                    :highlighted="$filters['document_request'] !== ''" />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table caption="Documents due for renewal">
            <x-slot:head>
                <tr>
                    <x-ui.sortable-column :label="'Dealer & Company'" column="dealer" :sort="$sort" />
                    <x-ui.sortable-column label="Document" column="document" :sort="$sort" />
                    <x-ui.sortable-column label="Expiry Date" column="expiry" :sort="$sort" />
                    <x-ui.sortable-column label="Remaining Validity" column="timing" :sort="$sort" />
                    <x-ui.sortable-column label="Status" column="status" :sort="$sort" />
                </tr>
            </x-slot:head>

            @foreach ($rows as $row)
                <tr class="cursor-pointer" data-row-href="{{ $row['url'] }}">
                    <td data-label="Dealer &amp; Company">
                        <div class="dd-dealer-cell">
                            <a class="dd-dealer-name hover:underline" href="{{ $row['url'] }}">{{ $row['site_name'] }}</a>
                            <span class="dd-dealer-company" title="{{ $row['company_name'] ?: 'Company not yet selected' }}">{{ $row['company_name'] ?: 'Company not yet selected' }}</span>
                        </div>
                    </td>

                    <td data-label="Document">
                        <a href="{{ $row['url'] }}" class="font-semibold text-[var(--ui-ink-strong)] no-underline">{{ $row['document_label'] }}</a>
                        <div class="text-xs text-[var(--ui-ink-muted)]">{{ $row['permit_number'] }}</div>
                    </td>

                    <td data-label="Expiry Date">
                        <div class="dd-updated-cell">{{ $row['expiry_date'] }}</div>
                    </td>

                    <td data-label="Remaining Validity">
                        <div class="dd-updated-cell">{{ $row['renewal_timing'] }}</div>
                    </td>

                    <td data-label="Status">
                        <x-ui.badge :variant="$row['badge_variant']" size="sm">
                            {{ $row['badge'] }}
                        </x-ui.badge>
                    </td>
                </tr>
            @endforeach

            @if ($rows->isEmpty())
                <x-slot:empty>
                    <div class="py-6 text-center">
                        <p class="font-bold text-[var(--ui-ink-strong)]">No documents match your filter.</p>
                        <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">Reset filters to view all tracked documents.</p>
                        <div class="mt-3">
                            <x-ui.button :href="route('permits-licenses.renewals.index')" variant="secondary" size="sm">
                                Reset Filters
                            </x-ui.button>
                        </div>
                    </div>
                </x-slot:empty>
            @endif
            @if ($pagination->hasPages())
                <x-slot:pagination>{{ $pagination->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>
    @endfragment
</x-app-layout>
