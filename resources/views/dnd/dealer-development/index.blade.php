@php
    use App\Support\DndDashboard;
    use Illuminate\Support\Str;

    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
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

        <div data-filter-region="dealer-development-list" class="grid min-w-0 gap-4">
            {{-- Filter Panel --}}
            <x-ui.panel>
            <div x-data="{
                period: @js($filters['updated']), from: @js($filters['updated_from']), to: @js($filters['updated_to']),
                start: '', end: '',
                formatDealerDate(value, month = 'long') {
                    return value ? new Date(value + 'T00:00:00').toLocaleDateString('en-US', { month, day: 'numeric', year: 'numeric' }) : ''
                },
                openRange() {
                    this.start = this.from
                    this.end = this.to
                    this.$refs.range.showModal()
                }
            }">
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

                    <div class="relative min-w-0" @change="if ($event.target.value === 'custom') openRange(); else period = $event.target.value">
                        <x-ui.filter-select
                            id="dd-filter-updated"
                            name="updated"
                            label="Last Updated"
                            icon="calendar"
                            all-label="Any time"
                            :options="$updatedOptions"
                            :value="$filters['updated']"
                            :highlighted="$filters['updated'] !== ''"
                        />
                        <button type="button" x-cloak x-show="period === 'custom'" @click="openRange()"
                            class="absolute top-0 right-0 text-xs font-semibold text-blue-700 underline"
                            aria-label="Edit custom date range" aria-haspopup="dialog">Edit</button>
                    </div>
                    <input type="hidden" name="updated_from" :value="from" :disabled="period !== 'custom'">
                    <input type="hidden" name="updated_to" :value="to" :disabled="period !== 'custom'">
                </x-ui.filter-toolbar>
                <x-ui.dialog id="dd-updated-range" title="Last Updated" x-ref="range"
                    @close="document.getElementById('dd-filter-updated').value = period">
                    <form id="dd-range-form" class="grid grid-cols-2 gap-4"
                        @submit.prevent="from = start; to = end; period = 'custom'; $refs.range.close()">
                        <x-ui.field label="Start date" for="dd-range-start" required>
                            <x-ui.dnd-date-input id="dd-range-start" model="start" short-month required autofocus />
                        </x-ui.field>
                        <x-ui.field label="End date" for="dd-range-end" required>
                            <x-ui.dnd-date-input id="dd-range-end" model="end" short-month required x-bind:min="start" />
                        </x-ui.field>
                    </form>
                    <x-slot:footer>
                        <x-ui.button type="button" variant="secondary" @click="$refs.range.close()">Cancel</x-ui.button>
                        <x-ui.button type="submit" form="dd-range-form">Set range</x-ui.button>
                    </x-slot:footer>
                </x-ui.dialog>
            </div>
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
                            <x-ui.button :href="route('dnd.dealer-development.create')" variant="primary" size="sm">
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
                        <td data-label="Submit Documents" @class(['dd-request-highlight-'.$filters['submit_documents'] => $filters['submit_documents'] !== ''])>
                            @if ($entry['business_permit_documents'] !== [])
                                <x-ui.document-request-preview
                                    :id="'permit-request-'.$entry['id']"
                                    completion-text="All files sent"
                                    :label="'To Permits & Licenses'"
                                    :count="count($entry['business_permit_document_needs'])"
                                    variant="in-progress"
                                    :completed="DndDashboard::requestCompleted($entry, 'received')"
                                    :documents="array_map(fn ($item) => $item + ['url' => DndDashboard::businessPermitDocumentUrl($entry, $item['key'])], $entry['business_permit_documents'])"
                                    empty-message="No applicable Business Permit documents."
                                />
                            @else
                                <span class="text-[var(--ui-ink-subtle)]">—</span>
                            @endif
                        </td>

                        <td data-label="Receive Documents"
                            @class(['max-sm:flex-col max-sm:!items-stretch max-sm:!text-left max-sm:before:!basis-auto', 'dd-request-highlight-'.$filters['receive_documents'] => $filters['receive_documents'] !== ''])>
                            @if ($entry['company_documents'] !== [])
                                <x-ui.document-request-preview
                                    :id="'outgoing-request-'.$entry['id']"
                                    :label="'From Permits & Licenses and BIR'"
                                    :count="count($entry['company_document_needs'])"
                                    variant="in-progress"
                                    :completed="$entry['company_document_needs'] === []"
                                    receipt-status
                                    show-received-count
                                    hide-received-suffix
                                    compact-received-count
                                    :href="DndDashboard::outgoingDocumentRequestUrl($entry)"
                                    :documents="$entry['company_documents']"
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
                        <div class="dd-empty-state">
                            @if ($filterQuery)
                                <p class="dd-empty-title">No dealer development records match your current filters.</p>
                                <p class="dd-empty-copy">Try adjusting your search or filter criteria, or start a new dealer development entry.</p>
                                <div class="dd-empty-actions">
                                    <x-ui.button :href="route('dnd.dealer-development.index')" variant="secondary" size="sm">
                                        Reset Filters
                                    </x-ui.button>
                                </div>
                            @else
                                <p class="dd-empty-title">No dealer development records yet.</p>
                                <p class="dd-empty-copy">Select Create New Dealer to start your first entry.</p>
                            @endif
                        </div>
                    </x-slot:empty>
                @endif
                @if ($entries->hasPages())
                    <x-slot:pagination>{{ $entries->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
            @include('dnd.dealer-development.partials.directory-export-dialog')
            @if ($canDelete && $dealerLabels)
                <x-ui.dialog id="deleteDealerApplications" x-ref="confirmation" variant="danger"
                    title="Delete selected dealer records?" description="This permanently deletes the listed dealers and their linked sites, permits, LTO applications, and private uploads. Shared company documents are kept.">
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
    </div>
</x-app-layout>
