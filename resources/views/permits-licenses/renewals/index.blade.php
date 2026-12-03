<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Document Renewals</h1>
    </x-slot:topbar-header>

    <div class="grid gap-5">
        <x-ui.panel>
            <x-ui.filter-toolbar
                :action="route('permits-licenses.renewals.index')"
                :reset-url="route('permits-licenses.renewals.index')"
                submit-label="Apply"
                aria-label="Filter renewals"
                class="[&_.ui-field-label]:sr-only"
            >
                <x-ui.filter-search
                    id="dr-filter-search"
                    label="Search"
                    :value="$filters['search']"
                    icon="search"
                    :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                    placeholder="Branch, permit, or number"
                />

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
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table caption="Documents due for renewal">
            <x-slot:head>
                <tr>
                    <th scope="col">Branch / Site</th>
                    <th scope="col">Document</th>
                    <th scope="col">Status</th>
                    <th scope="col">Renewal Timing</th>
                    <th scope="col">Expiry Date</th>
                    <th scope="col">Action</th>
                </tr>
            </x-slot:head>

            @foreach ($rows as $row)
                <tr class="cursor-pointer" data-row-href="{{ $row['url'] }}">
                    <td data-label="Branch / Site">
                        <div class="font-bold text-[var(--ui-ink-strong)]">{{ $row['site_name'] }}</div>
                        @if ($row['region'] !== '')
                            <div class="text-xs text-[var(--ui-ink-muted)]">{{ $row['region'] }}</div>
                        @endif
                    </td>

                    <td data-label="Document">
                        <div class="font-semibold text-[var(--ui-ink-strong)]">{{ $row['document_label'] }}</div>
                        <div class="text-xs text-[var(--ui-ink-muted)]">{{ $row['permit_number'] }}</div>
                    </td>

                    <td data-label="Status">
                        <x-ui.badge :variant="$row['badge_variant']" size="sm">
                            {{ $row['badge'] }}
                        </x-ui.badge>
                    </td>

                    <td data-label="Renewal Timing">
                        <span class="text-sm tabular-nums">{{ $row['renewal_timing'] }}</span>
                    </td>

                    <td data-label="Expiry Date">
                        <span class="text-sm font-semibold text-[var(--ui-ink)]">{{ $row['expiry_date'] }}</span>
                    </td>

                    <td data-label="Action">
                        <x-ui.button
                            :href="$row['url']"
                            :variant="$row['state'] === 'valid' ? 'secondary' : 'primary'"
                            size="sm"
                        >
                            {{ $row['state'] === 'valid' ? 'View' : 'Renew' }}
                        </x-ui.button>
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
        </x-ui.table>
    </div>
</x-app-layout>
