@php
    use App\Support\DndDashboard;
    use Illuminate\Support\Str;

    $filterQuery = array_filter($filters, fn ($value) => $value !== '');
    $canDelete = auth()->user()->isSystemAdministrator();
    $dealerLabels = $canDelete ? $entries->where('is_session_draft', false)->mapWithKeys(fn ($entry) => [
        $entry['dealer_application_id'] => $entry['dealer_name'].' · '.$entry['reference'],
    ])->all() : [];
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
                <x-ui.filter-toolbar
                    :action="route('dnd.dealer-development.index')"
                    :reset-url="route('dnd.dealer-development.index')"
                    submit-label="Apply Filters"
                    aria-label="Filter dealer development records"
                    class="!flex-wrap lg:[&>.ui-field:not(.dd-document-request-filter)]:!basis-36"
                >
                    <x-ui.filter-search
                        id="dd-filter-search"
                        label="Search Dealers"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Search ref, dealer, or company"
                    />

                    <x-ui.filter-select
                        id="dd-filter-company"
                        name="company"
                        label="Company"
                        all-label="All companies"
                        :options="$companyOptions"
                        :value="$filters['company']"
                        :highlighted="$filters['company'] !== ''"
                        icon="building-2"
                    />

                    <x-ui.filter-select
                        id="dd-filter-stage"
                        name="stage"
                        label="Current Stage"
                        all-label="All stages"
                        :options="$stageOptions"
                        :value="$filters['stage']"
                        :highlighted="$filters['stage'] !== ''"
                        icon="clipboard-list"
                    />

                    <x-ui.filter-select
                        id="dd-filter-status"
                        name="status"
                        label="Status"
                        all-label="All statuses"
                        :options="$statusOptions"
                        :value="$filters['status']"
                        :highlighted="$filters['status'] !== ''"
                        icon="filter"
                    />

                    <x-ui.filter-select
                        id="dd-filter-region"
                        name="region"
                        label="Region"
                        all-label="All regions"
                        :options="$regionOptions"
                        :value="$filters['region']"
                        :highlighted="$filters['region'] !== ''"
                        icon="map-pin"
                    />

                    <x-ui.filter-select
                        id="dd-filter-document-request"
                        name="document_request"
                        :label="DndDashboard::DOCUMENT_REQUEST_TITLE"
                        all-label="Any request status"
                        :options="$documentRequestOptions"
                        :value="$filters['document_request']"
                        :highlighted="$filters['document_request'] !== ''"
                        class="dd-document-request-filter !basis-56"
                    />
                </x-ui.filter-toolbar>
            </x-ui.panel>

            {{-- Existing Dealer Development Table --}}
            @if ($canDelete && $errors->any())
                <x-ui.alert variant="danger">{{ $errors->first() }}</x-ui.alert>
            @endif
            <div @if ($canDelete) x-data="{ dealers: @js($dealerLabels), selected: [], pending: [],
                confirmDeletion(ids) { this.pending = [...ids]; this.$refs.confirmation.showModal(); } }" @endif>
            <x-ui.table caption="Existing dealer development records" class="dd-entries-table workflow-activity">
                <x-slot:toolbar>
                    <div class="dd-table-header-bar">
                        <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                            Showing {{ number_format($entries->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('entry', $totalCount) }}
                        </p>
                        <div class="ml-auto flex flex-wrap items-center gap-2">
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
                        @if ($canDelete)
                            <th scope="col">
                                <input type="checkbox" aria-label="Select all visible dealers" @disabled(!$dealerLabels)
                                    :checked="selected.length > 0 && selected.length === Object.keys(dealers).length"
                                    x-effect="$el.indeterminate = selected.length > 0 && selected.length < Object.keys(dealers).length"
                                    @change="selected = $el.checked ? Object.keys(dealers) : []">
                            </th>
                        @endif
                        <th scope="col">Reference</th>
                        <th scope="col">Dealer &amp; Company</th>
                        <th scope="col">{{ DndDashboard::DOCUMENT_REQUEST_TITLE }}</th>
                        <th scope="col">Last Updated</th>
                        <th scope="col" class="branch-progress-column">Dealer Development Progress</th>
                        @if ($canDelete)<th scope="col">Actions</th>@endif
                    </tr>
                </x-slot:head>

                @foreach ($entries as $entry)
                    @php
                        $rowUrl = $entry['edit_url'] ?? route('dnd.dealer-development.create');
                    @endphp
                    <tr class="dd-clickable-row" data-row-href="{{ $rowUrl }}">
                        @if ($canDelete)
                            <td data-label="Select" @click.stop>
                                @unless ($entry['is_session_draft'])
                                    <input type="checkbox" value="{{ $entry['dealer_application_id'] }}" x-model="selected"
                                        aria-label="Select {{ $entry['dealer_name'] }} ({{ $entry['reference'] }})">
                                @endunless
                            </td>
                        @endif
                        <td data-label="Reference" class="dd-ref-col">
                            <a class="ui-table-ref" href="{{ $rowUrl }}">{{ $entry['reference'] }}</a>
                            @if ($entry['is_session_draft'])
                                <span class="dd-session-tag">Current Draft</span>
                            @endif
                        </td>

                        <td data-label="Dealer &amp; Company">
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name">{{ $entry['dealer_name'] }}</span>
                                <span class="dd-dealer-company" title="{{ $entry['company_name'] }}">{{ $entry['company_name'] }}</span>
                            </div>
                        </td>

                        <td data-label="{{ DndDashboard::DOCUMENT_REQUEST_TITLE }}"
                            class="max-sm:flex-col max-sm:!items-stretch max-sm:!text-left max-sm:before:!basis-auto">
                            @php
                                $outgoingCount = count($entry['company_document_needs']);
                                $incomingCount = count($entry['business_permit_document_needs']);
                                $outgoingPreviewId = 'outgoing-request-'.$entry['id'];
                                $permitPreviewId = 'permit-request-'.$entry['id'];
                                $requestRowClass = 'inline-flex w-fit cursor-pointer items-center rounded border px-1.5 py-0.5 text-left text-[11px] leading-tight font-medium transition-opacity hover:opacity-85 focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]';
                                $outgoingRowClass = $requestRowClass.' '.($outgoingCount > 0 ? 'ui-badge-info' : 'ui-badge-neutral');
                                $incomingRowClass = $requestRowClass.' '.($incomingCount > 0 ? 'ui-badge-in-progress' : 'ui-badge-neutral');
                                $popoverClass = 'fixed inset-auto m-0 max-h-[calc(100dvh-1rem)] w-64 max-w-[calc(100vw-1rem)] overflow-auto rounded-md border border-[var(--ui-divider)] bg-[var(--ui-surface)] p-1.5 text-left text-[11px] leading-tight text-[var(--ui-ink)] shadow-md';
                                $previewStatusLabel = fn (string $status): string => match ($status) {
                                    'valid' => 'Complete',
                                    'expired' => 'Expired',
                                    'address_pending' => 'Address review',
                                    'undecided' => 'Decision needed',
                                    default => 'Pending',
                                };
                                $previewIconClass = fn (array $item): string => match (true) {
                                    $item['passes_gate'] => 'size-3 shrink-0 text-[var(--ui-status-done)]',
                                    $item['status'] === 'expired' => 'size-3 shrink-0 text-[var(--ui-status-danger)]',
                                    default => 'size-3 shrink-0 text-[var(--ui-status-current-accent,#d97706)]',
                                };
                            @endphp
                            <div class="flex flex-col items-start gap-1">
                                <a href="{{ DndDashboard::outgoingDocumentRequestUrl($entry) }}"
                                    id="{{ $outgoingPreviewId }}-trigger"
                                    data-request-preview-target="{{ $outgoingPreviewId }}"
                                    data-permit-request-trigger
                                    class="{{ $outgoingRowClass }}">
                                    <span>{{ DndDashboard::DOCUMENT_REQUEST_TYPES['outgoing']['label'] }} - <span class="font-semibold tabular-nums">{{ $outgoingCount }} {{ Str::plural('file', $outgoingCount) }}</span></span>
                                </a>
                                <div id="{{ $outgoingPreviewId }}" popover="auto" data-permit-request-preview
                                    role="group" aria-labelledby="{{ $outgoingPreviewId }}-trigger"
                                    class="{{ $popoverClass }}">
                                    @if (($entry['company_documents'] ?? []) !== [])
                                        <ul class="grid gap-0.5">
                                            @foreach ($entry['company_documents'] as $item)
                                                <li class="flex items-center gap-1.5 px-1 py-1">
                                                    <x-dynamic-component :component="$item['passes_gate'] ? 'icons.check' : 'icons.clock'"
                                                        width="12" height="12" :class="$previewIconClass($item)" />
                                                    <span class="min-w-0 flex-1 font-medium">{{ $item['label'] }}</span>
                                                    <span class="shrink-0 text-[var(--ui-ink-muted)]">{{ $previewStatusLabel($item['status']) }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <p class="p-1 text-[var(--ui-ink-muted)]">No applicable Dealer Development documents.</p>
                                    @endif
                                </div>
                                <button type="button" id="{{ $permitPreviewId }}-trigger" popovertarget="{{ $permitPreviewId }}"
                                    data-permit-request-trigger class="{{ $incomingRowClass }}">
                                    <span>{{ DndDashboard::DOCUMENT_REQUEST_TYPES['incoming']['label'] }} - <span class="font-semibold tabular-nums">{{ $incomingCount }} {{ Str::plural('file', $incomingCount) }}</span></span>
                                </button>
                                <div id="{{ $permitPreviewId }}" popover="auto" data-permit-request-preview
                                    role="group" aria-labelledby="{{ $permitPreviewId }}-trigger"
                                    class="{{ $popoverClass }}">
                                    @if ($entry['business_permit_documents'] !== [])
                                        <ul class="grid gap-0.5">
                                            @foreach ($entry['business_permit_documents'] as $item)
                                                <li>
                                                    <a href="{{ DndDashboard::businessPermitDocumentUrl($entry, $item['key']) }}"
                                                        class="flex items-center gap-1.5 rounded px-1 py-1 text-inherit no-underline transition-colors hover:bg-[var(--ui-surface-subtle)] focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]">
                                                        <x-dynamic-component :component="$item['passes_gate'] ? 'icons.check' : 'icons.clock'"
                                                            width="12" height="12" :class="$previewIconClass($item)" />
                                                        <span class="min-w-0 flex-1 font-medium">{{ $item['label'] }}</span>
                                                        <span class="shrink-0 text-[var(--ui-ink-muted)]">{{ $previewStatusLabel($item['status']) }}</span>
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <p class="p-1 text-[var(--ui-ink-muted)]">No applicable Business Permit documents.</p>
                                    @endif
                                </div>
                            </div>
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
            </x-ui.table>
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
