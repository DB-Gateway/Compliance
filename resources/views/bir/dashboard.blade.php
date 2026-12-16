<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title ui-page-header-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    @php
        $url = fn ($status) => route('dashboard', $status === 'all' ? [] : ['activity' => $status]).'#recent-activity';
        $statusOptions = ['pending' => 'Pending', 'completed' => 'Completed'];
        $statusBadgeVariant = ['pending' => 'in-progress', 'completed' => 'resolved'];
    @endphp

    <div class="branch-dashboard workflow-dashboard">
        <x-ui.dashboard-cards :columns="2" aria-label="BIR workflow summary">
            <x-ui.dashboard-card title="Received Requests" :href="$url('pending')" :active="$activity === 'pending'"
                :substats="[
                    ['label' => 'From DND', 'count' => $pending, 'state' => 'pending', 'href' => $url('pending')],
                    ['label' => 'Completed', 'count' => $completed, 'state' => 'completed', 'href' => $url('completed')],
                ]" />
            <x-ui.dashboard-card title="All Activity" icon="file-text" tone="review" :value="$total"
                :href="$url('all')" :active="$activity === 'all'" />
        </x-ui.dashboard-cards>

        <x-ui.table id="recent-activity" caption="Recent Activity" class="workflow-activity dd-entries-table">
            <x-slot:toolbar>
                <div class="flex w-full items-center justify-between">
                    <h2 class="font-semibold">Recent Activity @if ($activity !== 'all') · {{ $statusOptions[$activity] }}@endif</h2>
                    <a class="branch-view-all" href="{{ route('bir.supporting-documents.index') }}">View DND Documents</a>
                </div>
            </x-slot:toolbar>
            @include('bir.supporting-documents.rows', ['documentLabel' => 'Financial Statement'])
            @if ($entries->isEmpty())
                <x-slot:empty>No matching Financial Statement requests.</x-slot:empty>
            @endif
        </x-ui.table>
    </div>
</x-app-layout>
