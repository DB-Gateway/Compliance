@php
    use App\Models\CorporateDocument;
    use App\Support\DndDashboard;
    use Illuminate\Support\Str;

    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $dashboardRequestColumn = match ($filters['document_request']) {
        'incoming', 'incoming_completed' => 'submit_documents',
        'outgoing', 'outgoing_completed' => 'receive_documents',
        default => null,
    };
    $dashboardRequestCue = $dashboardRequestColumn && $filters[$dashboardRequestColumn] !== ''
        ? 'dd-dashboard-request-'.$filters[$dashboardRequestColumn] : '';
    $showDealerStatus = $dealerStatusOptions !== [];
    $canDelete = auth()->user()->isSystemAdministrator();
    $dealerSelection = $entries->where('is_session_draft', false)->mapWithKeys(fn ($entry) => [
        $entry['dealer_application_id'] => true,
    ])->all();
    $dealerLabels = $canDelete ? $entries->where('is_session_draft', false)->mapWithKeys(fn ($entry) => [
        $entry['dealer_application_id'] => $entry['dealer_name'].' · '.$entry['reference'],
    ])->all() : [];
    $reportDealers = $entries->where('is_session_draft', false)->keyBy('dealer_application_id')
        ->map(fn ($entry) => [
            'reference' => $entry['reference'],
            'name' => $entry['dealer_name'],
            'company' => $entry['company_name'],
            'status' => $entry['dealer_status'] === \App\Models\Site::DEALER_STATUS_CLOSED ? 'Closed' : 'Active',
        ])->all();
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Dealer Development</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        @if (session('dealer_development_status'))
            <x-ui.alert variant="success" :dismissible="true">
                {{ session('dealer_development_status') }}
            </x-ui.alert>
        @endif

        @fragment('filter-dealers')
        <div data-filter-region="dealer-development-list" class="grid min-w-0 gap-4">
            {{-- Filter Panel --}}
            <x-ui.panel>
                <x-ui.filter-toolbar
                    :action="route('dnd.dealer-development.index')"
                    :reset-url="route('dnd.dealer-development.index')"
                    submit-label="Apply"
                    aria-label="Filter dealer development records"
                    :class="$showDealerStatus ? 'dd-directory-filters dd-directory-filters-with-dealer-status' : 'dd-directory-filters'"
                >
                    <x-ui.sort-inputs :sort="$sort" />
                    <x-ui.filter-search
                        id="dd-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Search dealers"
                    />

                    <x-ui.filter-select
                        id="dd-filter-company"
                        name="company"
                        label="Company"
                        icon="building-2"
                        all-label="All"
                        :options="$companyOptions"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                    />

                    @if ($showDealerStatus)
                        <x-ui.filter-select
                            id="dd-filter-dealer-status"
                            name="dealer_status"
                            label="Dealer Status"
                            icon="circle-dot"
                            all-label="All"
                            :options="$dealerStatusOptions"
                            :value="$filters['dealer_status']"
                            :highlighted="$filters['dealer_status'] !== ''"
                        />
                    @endif

                    @foreach (['submit_documents' => 'Submit Documents', 'receive_documents' => 'Receive Documents'] as $key => $label)
                        <x-ui.filter-select
                            :id="'dd-filter-'.str_replace('_', '-', $key)"
                            :name="$key"
                            :label="$label"
                            :icon="$key === 'submit_documents' ? 'upload' : 'download'"
                            all-label="All"
                            :options="$documentStatuses"
                            :value="$filters[$key]"
                            :highlighted="$filters[$key] !== ''"
                        />
                    @endforeach

                    <x-ui.filter-select
                        id="dd-filter-status"
                        name="status"
                        label="Progress"
                        icon="filter"
                        all-label="All"
                        :options="$statusOptions"
                        :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''"
                    />

                    <x-ui.date-range-filter
                        id="dd-filter-updated"
                        name="updated"
                        label="Last Updated"
                        :options="$updatedOptions"
                        :value="$filters['updated']"
                        :from="$filters['updated_from']"
                        :to="$filters['updated_to']"
                        dialog-id="dd-updated-range"
                        dialog-title="Last Updated"
                    />
                </x-ui.filter-toolbar>
            </x-ui.panel>

            {{-- Existing Dealer Development Table --}}
            @if ($canDelete && $errors->any())
                <x-ui.alert variant="danger">{{ $errors->first() }}</x-ui.alert>
            @endif
            @if ($errors->dealerExport->any())
                <x-ui.alert variant="danger">{{ $errors->dealerExport->first() }}</x-ui.alert>
            @endif
            <div x-data="{ dealers: @js($dealerLabels), selectableDealers: @js($dealerSelection), reportDealers: @js($reportDealers),
                selected: [], pending: [], reportSelection: [],
                confirmDeletion(ids) { this.pending = [...ids]; this.$refs.confirmation.showModal(); },
                previewReport() { this.reportSelection = [...this.selected]; this.$refs.reportPreview.showModal(); } }">
            <x-ui.table caption="Existing dealer development records" class="dd-entries-table workflow-activity">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                            @if ($entries->hasPages())
                                Showing {{ $entries->firstItem() }}–{{ $entries->lastItem() }} of {{ number_format($entries->total()) }} matching entries
                            @else
                                Showing {{ number_format($entries->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('entry', $totalCount) }}
                            @endif
                        </p>
                        <div class="ml-auto flex flex-wrap items-center gap-2">
                            <x-ui.export-button disabled x-bind:disabled="!selected.length"
                                aria-controls="dealerDevelopmentExport" @click="previewReport()">
                                Export Report
                            </x-ui.export-button>
                            @if ($canDelete && $dealerLabels)
                                <x-ui.button type="button" variant="soft-danger" size="sm" x-cloak x-show="selected.length"
                                    @click="confirmDeletion(selected)">Delete selected (<span x-text="selected.length"></span>)</x-ui.button>
                            @endif
                            <x-ui.button :href="route('dnd.dealer-development.create')" x-prefetch-dealer variant="primary" size="sm">
                                <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                                <span>Create New Dealer</span>
                            </x-ui.button>
                        </div>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col" class="dd-selection-column">
                            <input class="dd-directory-checkbox" type="checkbox" aria-label="Select all visible dealers" @disabled(!$dealerSelection)
                                :checked="selected.length > 0 && selected.length === Object.keys(selectableDealers).length"
                                x-effect="$el.indeterminate = selected.length > 0 && selected.length < Object.keys(selectableDealers).length"
                                @change="selected = $el.checked ? Object.keys(selectableDealers) : []">
                        </th>
                        @unless ($showDealerStatus)
                            <x-ui.sortable-column label="Reference" column="reference" :sort="$sort" />
                        @endunless
                        @if ($showDealerStatus)
                            <x-ui.sortable-column label="Dealer Status" column="dealer_status" :sort="$sort" class="dd-dealer-status-column" />
                        @endif
                        <x-ui.sortable-column :label="'Dealer & Company'" column="dealer" :sort="$sort" />
                        <x-ui.sortable-column label="Submit Documents" column="received" :sort="$sort" />
                        <x-ui.sortable-column label="Receive Documents" column="sent" :sort="$sort" />
                        <x-ui.sortable-column label="Last Updated" column="updated" :sort="$sort" />
                        <x-ui.sortable-column label="Dealer Development Progress" column="progress" :sort="$sort" class="branch-progress-column" />
                        @if ($canDelete)<th scope="col">Actions</th>@endif
                    </tr>
                </x-slot:head>

                @foreach ($entries as $entry)
                    @php
                        $rowUrl = $entry['edit_url'] ?? route('dnd.dealer-development.create');
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $rowUrl }}">
                        <td data-label="Select" class="dd-selection-column" @click.stop>
                            @unless ($entry['is_session_draft'])
                                <input class="dd-directory-checkbox" type="checkbox" value="{{ $entry['dealer_application_id'] }}" x-model="selected"
                                    aria-label="Select {{ $entry['dealer_name'] }} ({{ $entry['reference'] }})">
                            @endunless
                        </td>
                        @unless ($showDealerStatus)
                            <td data-label="Reference" class="dd-ref-col">
                                <a class="ui-table-ref" href="{{ $rowUrl }}">{{ $entry['reference'] }}</a>
                                @if ($entry['is_session_draft'])
                                    <span class="dd-session-tag">Current Draft</span>
                                @endif
                            </td>
                        @endunless

                        @if ($showDealerStatus)
                            <td data-label="Dealer Status" class="dd-dealer-status-column">
                                <x-ui.badge :variant="$entry['dealer_status'] === 'closed' ? 'neutral' : 'active'" class="dd-directory-status-badge">
                                    {{ $dealerStatusOptions[$entry['dealer_status']] }}
                                </x-ui.badge>
                            </td>
                        @endif

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                @if ($showDealerStatus)
                                    <a class="dd-dealer-name hover:underline" href="{{ $rowUrl }}">{{ $entry['dealer_name'] }}</a>
                                @else
                                    <span class="dd-dealer-name">{{ $entry['dealer_name'] }}</span>
                                @endif
                                <span class="dd-dealer-company" title="{{ $entry['company_name'] }}">{{ $entry['company_name'] }}</span>
                                @if ($showDealerStatus && $entry['is_session_draft'])
                                    <span class="dd-session-tag">Current Draft</span>
                                @endif
                            </div>
                        </td>
                        <td data-label="Submit Documents" @class([$dashboardRequestCue => $dashboardRequestColumn === 'submit_documents'])>
                            @if ($entry['business_permit_documents'] !== [])
                                <x-ui.document-request-preview
                                    :id="'permit-request-'.$entry['id']"
                                    label="To Permits & Licenses"
                                    :documents="array_map(fn ($item) => $item + ['url' => DndDashboard::businessPermitDocumentUrl($entry, $item['key'])], $entry['business_permit_documents'])"
                                    empty-message="No applicable Business Permit documents."
                                />
                            @else
                                <span class="text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>

                        <td data-label="Receive Documents"
                            @class(['max-sm:flex-col max-sm:!items-stretch max-sm:!text-left max-sm:before:!basis-auto', $dashboardRequestCue => $dashboardRequestColumn === 'receive_documents'])>
                            @if ($entry['company_documents'] !== [])
                                <x-ui.document-request-preview
                                    :id="'outgoing-request-'.$entry['id']"
                                    label="Receive Documents"
                                    :href="DndDashboard::outgoingDocumentRequestUrl($entry)"
                                    :documents="$entry['company_documents']"
                                    :document-groups="[
                                        'From Permits & Licenses' => array_intersect_key($entry['company_documents'], CorporateDocument::SHARED_TYPES),
                                        'From BIR' => array_intersect_key($entry['company_documents'], CorporateDocument::BIR_TYPES),
                                    ]"
                                    empty-message="No applicable Dealer Development documents."
                                />
                            @else
                                <span class="text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>

                        <td data-label="Last Updated">
                            <div class="dd-updated-cell">
                                <span>{{ $entry['updated_at'] }}</span>
                                <small>{{ $entry['updated_by'] }}</small>
                            </div>
                        </td>

                        <td data-label="Dealer Development Progress" class="branch-progress-column">
                            <x-ui.branch-progress
                                :progress="DndDashboard::dealerProgress($entry, $progressSections)"
                                label="Dealer Development Progress" :pending-is-current="true"
                            />
                        </td>
                        @if ($canDelete)
                            <td data-label="Actions" @click.stop>
                                @unless ($entry['is_session_draft'])
                                    <x-ui.button type="button" variant="soft-danger" size="sm" value="{{ $entry['dealer_application_id'] }}"
                                        aria-label="Delete {{ $entry['dealer_name'] }}" @click="confirmDeletion([$el.value])">Delete</x-ui.button>
                                @endunless
                            </td>
                        @endif
                    </tr>
                @endforeach

                @if ($entries->isEmpty())
                    <x-slot:empty>
                        @if ($filterQuery)
                            <x-ui.empty-state
                                title="No dealer development records match your current filters."
                                description="Try adjusting your search or filter criteria, or start a new dealer development entry."
                            >
                                <x-slot:actions>
                                    <x-ui.button :href="route('dnd.dealer-development.index')" variant="secondary" size="sm">
                                        Reset Filters
                                    </x-ui.button>
                                </x-slot:actions>
                            </x-ui.empty-state>
                        @else
                            <x-ui.empty-state
                                title="No dealer development records yet."
                                description="Select Create New Dealer to start your first entry."
                            />
                        @endif
                    </x-slot:empty>
                @endif
                @if ($entries->hasPages())
                    <x-slot:pagination>{{ $entries->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
            @include('dnd.dealer-development.partials.directory-export-dialog')
            @if ($canDelete && $dealerLabels)
                <x-ui.dialog id="deleteDealerApplications" x-ref="confirmation" variant="danger"
                    title="Delete selected dealer records?" description="This permanently deletes the listed dealers and their linked sites, permits, LTO records, Inventory worksheets, archives, directory files, and private uploads. Shared company documents and leases shared with other dealers are kept.">
                    <ul class="list-disc pl-5 max-h-48 overflow-y-auto">
                        <template x-for="id in pending" :key="id"><li x-text="dealers[id]"></li></template>
                    </ul>
                    <x-slot:footer>
                        <x-ui.button type="button" variant="secondary" autofocus @click="$refs.confirmation.close()">Cancel</x-ui.button>
                        <form method="POST" action="{{ route('dnd.dealer-development.destroy', $filterQuery) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="selection" :value="JSON.stringify(pending)">
                            <x-ui.button variant="danger">Delete</x-ui.button>
                        </form>
                    </x-slot:footer>
                </x-ui.dialog>
            @endif
            </div>
        </div>
        @endfragment
    </div>
</x-app-layout>
