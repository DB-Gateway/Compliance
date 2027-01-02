@php
    use App\Models\CorporateDocument;
    use App\Support\DndDashboard;

    $isBirDashboard = ($dashboardRole ?? null) === 'bir';
    $activityUrl = fn (string $key, bool $preserveFilters = true) => route('dashboard', array_filter([
        'activity' => $key === 'all' ? '' : $key,
        'search' => $preserveFilters ? $search : '',
        'region' => $preserveFilters ? $region : '',
    ], fn ($value) => $value !== '')).'#recent-activity';
    $cardUrl = fn (string $key) => $activityUrl($key, ! $isBirDashboard);
    $resetUrl = $activityUrl('all', false);
    $substats = fn (array $labels, array $states = []) => collect($labels)->map(fn ($label, $key) => [
        'label' => $label, 'count' => $counts[$key], 'href' => $cardUrl($key),
        'active' => $filter === $key, 'state' => $states[$key] ?? 'neutral',
    ])->values()->all();
    $dealerFilters = ['in_progress' => 'Pending', 'completed' => 'Completed'];
    $attentionFilters = ['lease_end' => 'Lease End Date', 'project_end' => 'Project End Date'];
    $isAttention = in_array($filter, ['attention', ...array_keys($attentionFilters)], true);
    $filterLabels = ['incomplete' => 'Incomplete applications', 'completed' => 'Completed applications', 'missing' => 'Lacking documents',
        'business' => 'Lacking documents for business permit', 'lease' => 'Lacking lease documents', 'project' => 'Lacking project documents',
        'expiring' => 'Expiring documents', 'expired' => 'Expired documents'];
    if (! $isBirDashboard) {
        $dealerDevelopmentUrl = fn (?string $status = null, ?string $dealerStatus = null) => route('dnd.dealer-development.index', array_filter([
            'status' => $status, 'dealer_status' => $dealerStatus, 'search' => $search, 'region' => $region,
        ], fn ($value) => $value !== '' && $value !== null));
        $dealerStatusEnabled = (bool) config('compliance.features.dealer_operational_status');
        $dealerStatusUrl = fn (string $status) => $dealerDevelopmentUrl(dealerStatus: $dealerStatusEnabled ? $status : null);
        $dealerSubstats = [
            ['label' => 'Pending', 'count' => $counts['in_progress'], 'href' => $dealerDevelopmentUrl('incomplete'), 'state' => 'pending'],
            ['label' => 'Completed', 'count' => $counts['completed'], 'href' => $dealerDevelopmentUrl('completed'), 'state' => 'completed'],
        ];
        $documentRequestUrl = fn (string $type) => route('dnd.dealer-development.index', array_filter([
            'document_request' => $type, 'search' => $search, 'region' => $region,
        ], fn ($value) => $value !== ''));
        $documentSubstat = fn (string $type, string $label, string $state) => [
            'label' => $label, 'count' => $counts[DndDashboard::DOCUMENT_REQUEST_TYPES[$type]['activity']],
            'href' => $documentRequestUrl($type), 'state' => $state,
        ];
        $receivedSubstats = [$documentSubstat('incoming', 'Pending', 'pending'),
            ['label' => 'Completed', 'count' => $counts['received_requests_completed'], 'href' => $documentRequestUrl('incoming_completed'), 'state' => 'completed']];
        $sentSubstats = [
            $documentSubstat('outgoing', 'Pending', 'pending'),
            ['label' => 'Completed', 'count' => $counts['sent_requests_completed'], 'href' => $documentRequestUrl('outgoing_completed'), 'state' => 'completed'],
        ];
        $documentFilters = array_column(DndDashboard::DOCUMENT_REQUEST_TYPES, 'label', 'activity');
        $filterLabels = array_replace($filterLabels, $dealerFilters, $attentionFilters, DndDashboard::DOCUMENT_FILTERS, $documentFilters, [
            'ready_to_complete' => 'Ready to Complete', 'attention' => 'Deadline Tracker', 'missing' => DndDashboard::DOCUMENT_REQUEST_TITLE,
        ]);
    }
@endphp

<div class="branch-dashboard workflow-dashboard">
    <x-ui.dashboard-cards :columns="$isBirDashboard ? 3 : 4" :aria-label="$isBirDashboard ? 'BIR workflow summary' : 'DND workflow summary'">
        <x-ui.dashboard-card title="Dealer Development" icon="building-2" tone="review"
            :href="$isBirDashboard ? $cardUrl('applications') : $dealerDevelopmentUrl()"
            :active="$isBirDashboard && $filter === 'applications'"
            :substats="$isBirDashboard
                ? $substats(['incomplete' => 'Incomplete', 'completed' => 'Completed'], ['incomplete' => 'pending', 'completed' => 'completed'])
                : $dealerSubstats" />
        @if ($isBirDashboard)
            <x-ui.dashboard-card title="Lacking Documents" icon="clipboard-list" tone="neutral"
                :substats="$substats(['business' => 'For Business Permit', 'lease' => 'Lease Documents', 'project' => 'Project Plan'])"
                :href="$cardUrl('missing')" :active="$filter === 'missing'" />
            <x-ui.dashboard-card-stack>
                <x-ui.dashboard-card title="Expiring Documents" icon="clock" tone="warning"
                    :value="$counts['expiring']" :href="$cardUrl('expiring')" :active="$filter === 'expiring'" :small="true" />
                <x-ui.dashboard-card title="Expired Documents" icon="calendar" tone="danger"
                    :value="$counts['expired']" :href="$cardUrl('expired')" :active="$filter === 'expired'" :small="true" />
            </x-ui.dashboard-card-stack>
        @else
            <x-ui.dashboard-card title="Submit Documents" icon="send" tone="current"
                :substats="$receivedSubstats" :href="$documentRequestUrl('incoming')" />
            <x-ui.dashboard-card title="Receive Documents" icon="download" tone="request"
                :substats="$sentSubstats" :href="$documentRequestUrl('outgoing')" />
            <x-ui.dashboard-card-stack>
                <x-ui.dashboard-card title="Active Dealers" icon="circle-check" tone="done"
                    :value="$dealerStatusCounts['active'] ?? 0" :href="$dealerStatusUrl('active')" :small="true" />
                <x-ui.dashboard-card title="Closed Dealers" icon="circle-minus" tone="neutral"
                    :value="$dealerStatusCounts['closed'] ?? 0" :href="$dealerStatusUrl('closed')" :small="true" />
            </x-ui.dashboard-card-stack>
        @endif
    </x-ui.dashboard-cards>

    @if ($isBirDashboard)
        <x-ui.filter-toolbar :action="route('dashboard').'#recent-activity'" :reset-url="$resetUrl" submit-label="Filter" aria-label="Activity filters" class="permits-dashboard-filters dnd-dashboard-filters">
            <x-ui.filter-search id="dnd-activity-search" label="" :value="$search" icon="search" aria-label="Search activity" placeholder="Search reference or title" />
            <x-ui.filter-select id="dnd-activity-region" name="region" :label="null" all-label="All regions" :options="collect($regions)->mapWithKeys(fn ($option) => [$option => $option])->all()" :value="$region" icon="map-pin" select-aria-label="Region" />
            <x-ui.filter-select id="dnd-activity-type" name="activity" :label="null" all-label="All types" :options="['applications' => 'Dealer Application', 'renewals' => 'Renewal'] + (isset($filterLabels[$filter]) ? [$filter => $filterLabels[$filter]] : [])" :value="$filter === 'all' ? '' : $filter" icon="filter" select-aria-label="Activity type" />
        </x-ui.filter-toolbar>
    @endif

    @unless ($isBirDashboard)
        <div class="dnd-dashboard-main">
    @endunless
    <x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity">
        <x-slot:toolbar>
            <x-ui.activity-toolbar
                :tabs="collect(['all' => 'All', 'applications' => 'Dealer Application', 'renewals' => 'Renewal'])->map(fn ($label, $key) => [
                    'label' => $label,
                    'href' => $activityUrl($key),
                    'active' => $filter === $key,
                    'count' => $typeCounts[$key],
                ])->all()"
                :view-all-url="$cardUrl('all')"
            >
                @isset($filterLabels[$filter])<p class="branch-meta mt-2">{{ $filterLabels[$filter] }}</p>@endisset
            </x-ui.activity-toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <tr>
                <th scope="col">Activity</th>
                <th scope="col">Type</th>
                <th scope="col" class="branch-updated-column">Last Updated</th>
                <th scope="col" class="branch-progress-column">{{ $isBirDashboard ? 'Activity Progress' : 'Status' }}</th>
            </tr>
        </x-slot:head>
        @foreach ($rows as $row)
            @php($deadline = $isAttention ? ($row['project_deadline'] ?? null) : null)
            <tr class="cursor-pointer" data-row-href="{{ $row['url'] }}">
                <td data-label="Activity"><div>
                    <a class="ui-table-ref" href="{{ $row['url'] }}">{{ $row['reference'] }}</a>
                    <p class="branch-subject">@if ($row['type'] === 'Renewal'){{ $row['subject'] }} · @endif{{ $row['dealer'] }}</p>
                    @if ($row['type'] === 'Dealer Application')
                        <p class="branch-meta">{{ ucfirst($row['dealer_status'] ?? 'active') }}</p>
                    @endif
                </div></td>
                <td data-label="Type" class="branch-type">
                    <span class="branch-type-label">{{ $row['type'] === 'Renewal' ? 'Lease' : ($row['type'] === 'Dealer Application' ? 'Dealer Development' : $row['type']) }}</span>
                </td>
                <td data-label="Last Updated" class="branch-updated-column">
                    @if ($row['updated'])<time class="branch-updated-time" datetime="{{ $row['updated']->toAtomString() }}">{{ $row['updated']->format('M j, Y, g:i A') }}</time>@else <span class="branch-updated-time">Update time unavailable</span> @endif
                </td>
                <td data-label="{{ $isBirDashboard ? 'Activity Progress' : 'Status' }}" class="branch-progress-column">
                    @if ($isBirDashboard)
                        <x-ui.branch-progress :progress="$row['progress']" label="Activity progress" />
                    @elseif ($row['type'] === 'Dealer Application')
                        @php($isCompleted = in_array('completed', $row['tags'], true))
                        <x-ui.badge :variant="$isCompleted ? 'done' : 'in-progress'" size="sm">{{ $isCompleted ? 'Completed' : 'Pending' }}</x-ui.badge>
                    @elseif ($row['type'] === 'Renewal')
                        @php($leaseStatus = ($row['validity']['status'] ?? '') === 'Valid' ? 'Active' : ($row['validity']['status'] ?? 'Unknown'))
                        <x-ui.badge :variant="match ($leaseStatus) { 'Active' => 'active', 'Expiring' => 'in-progress', 'Expired' => 'danger', default => 'neutral' }" size="sm">{{ $leaseStatus }}</x-ui.badge>
                    @else
                        <x-ui.badge variant="neutral" size="sm">—</x-ui.badge>
                    @endif
                    @if ($deadline)
                        <p class="branch-meta mt-2">
                            Project Target Date ·
                            <time datetime="{{ $deadline['date']->toDateString() }}">{{ $deadline['date']->format('M j, Y') }}</time> ·
                            {{ $deadline['status'] }}
                        </p>
                    @endif
                    @if (! empty($row['company_document_needs']))
                        <ul class="branch-meta mt-2" aria-label="Documents needed">
                            @foreach ($row['company_document_needs'] as $type => $label)
                                <li>{{ $label }} · {{ isset(CorporateDocument::BIR_TYPES[$type]) ? 'BIR' : 'Permits & Licenses' }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if (! empty($row['business_permit_document_needs']))
                        <ul class="branch-meta mt-2" aria-label="Documents needed for Business Permits">
                            @foreach ($row['business_permit_document_needs'] as $document)
                                <li><a class="ui-table-ref" href="{{ $document['url'] }}">{{ $document['label'] }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                    @if (! empty($row['missing_files']))
                        <details class="mt-2 text-xs">
                            <summary class="cursor-pointer">Missing documents</summary>
                            {{ implode(', ', $row['missing_files']) }}
                        </details>
                    @endif
                </td>
            </tr>
        @endforeach
        @if ($rows->isEmpty())
            <x-slot:empty>No activity matches these filters. <a class="ui-table-ref" href="{{ $resetUrl }}">Show all activity</a></x-slot:empty>
        @endif
        @if (! $isBirDashboard && $rows instanceof \Illuminate\Pagination\LengthAwarePaginator && $rows->hasPages())
            <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
        @endif
    </x-ui.table>
    @unless ($isBirDashboard)
            @include('dnd.leases-dashboard-card', ['leaseSummary' => $leaseSummary])
        </div>
    @endunless
    @if ($isBirDashboard)
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button :href="route('bir.supporting-documents.index')">View BIR Documents</x-ui.button>
        </div>
    @endif
</div>
