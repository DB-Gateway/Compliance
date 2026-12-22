@php
    $indexUrl = route('inventory.tasks.index');
    $statuses = ['pending' => 'Pending', 'completed' => 'Completed'];
    $hasFilters = $filters['search'] !== '' || $filters['status'] !== '';
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @fragment('filter-inventory-tasks')
    <div data-filter-region="inventory-tasks" class="dd-index-page grid min-w-0 gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" dismissible>{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.panel>
            <x-ui.filter-toolbar :action="$indexUrl" :reset-url="$indexUrl"
                submit-label="Apply Filters" aria-label="Filter inventory renewal tasks">
                <x-ui.filter-search id="inventory-task-search" label="Search Renewal Tasks" icon="search"
                    :value="$filters['search']" placeholder="Search site reference, dealership, or company"
                    :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null" />
                <x-ui.filter-select id="inventory-task-status" name="status" label="Status" all-label="All statuses"
                    :options="$statuses" :value="$filters['status']" :highlighted="$filters['status'] !== ''" icon="filter" />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table caption="Shared LTO renewal unsold-unit tasks" class="dd-entries-table">
            <x-slot:toolbar>
                <div class="grid gap-1">
                    <div class="dd-table-header-title-wrap">
                        <h2 class="dd-table-header-title">Shared Renewal Tasks</h2>
                        <span class="dd-table-count-pill">{{ $rows->total() }} {{ Str::plural('task', $rows->total()) }}</span>
                    </div>
                    <p class="ui-field-hint">Unsold-unit tasks requested by Sales Support for LTO accreditation renewals.</p>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">Site Reference</th>
                    <th scope="col">Dealership &amp; Company</th>
                    <th scope="col">Unsold Units</th>
                    <th scope="col">Status</th>
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                @php($taskUrl = $row['url'])
                <tr class="dd-clickable-row" data-row-href="{{ $taskUrl }}">
                    <td data-label="Site Reference" class="dd-ref-col">
                        <a class="ui-table-ref" href="{{ $taskUrl }}">{{ $row['reference_code'] }}</a>
                        @if ($row['cycle'])
                            <p class="ui-field-hint">Renewal cycle {{ $row['cycle'] }}</p>
                        @endif
                    </td>
                    <td data-label="Dealership &amp; Company">
                        <div class="dd-dealer-cell">
                            <span class="dd-dealer-name">{{ $row['operating_name'] }}</span>
                            <span class="dd-dealer-company" title="{{ $row['legal_name'] }}">{{ $row['legal_name'] }}</span>
                        </div>
                    </td>
                    <td data-label="Unsold Units">{{ $row['unit_count'] }}</td>
                    <td data-label="Status">
                        <x-ui.single-document-request :id="'inventory-request-'.$loop->index" recipient="Sales Support"
                            document="Signed Unsold-Unit List" :status="$row['status']" :href="$taskUrl" />
                    </td>
                </tr>
            @empty
                <x-slot:empty>
                    <div class="dd-empty-state">
                        <p class="dd-empty-title">{{ $hasFilters ? 'No renewal tasks match your filters.' : 'No renewal unsold-unit tasks yet.' }}</p>
                    </div>
                </x-slot:empty>
            @endforelse

            @if ($rows->hasPages())
                <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
            @endif
        </x-ui.table>
    </div>
    @endfragment
</x-app-layout>
