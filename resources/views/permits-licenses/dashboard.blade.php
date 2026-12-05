<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Permits &amp; Licenses Dashboard</h1>
    </x-slot:topbar-header>

    <div class="branch-dashboard workflow-dashboard">
        @if (session('permits_entry_blocked'))
            <x-ui.toast variant="warning" title="No dealerships available">
                No dealerships are available to start permit work.
            </x-ui.toast>
        @endif
        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.dashboard-cards :columns="3" aria-label="Permits and Licenses summary">
            <x-ui.dashboard-card title="All Activity" icon="clipboard-list" tone="all"
                :value="$activity['total']" :href="route('permits-licenses.dashboard').'#recent-activity'" />
            <x-ui.dashboard-card title="Permits" icon="clipboard-check" tone="review" hint="DND documents needed"
                :href="route('permits-licenses.dealer-compliance.index')"
                :pending="['label' => 'Incomplete', 'count' => $metrics['incomplete_packages']]"
                :completed="['label' => 'Completed', 'count' => $metrics['completed_packages']]" />
            <x-ui.dashboard-card title="Renewal" icon="calendar" tone="warning"
                :href="route('permits-licenses.renewals.index')"
                :substats="[
                    ['label' => 'Expiring permits', 'count' => $metrics['expiring_total'] - $metrics['expired_total'], 'href' => route('permits-licenses.renewals.index', ['window' => 'expiring'])],
                    ['label' => 'Due permits', 'count' => $metrics['expired_total'], 'href' => route('permits-licenses.renewals.index', ['window' => 'expired'])],
                ]" />
        </x-ui.dashboard-cards>

        @include('permits-licenses.dashboard-activity')
    </div>
</x-app-layout>
