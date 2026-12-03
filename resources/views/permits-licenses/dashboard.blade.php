<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Permits &amp; Licenses Dashboard</h1>
    </x-slot:topbar-header>

    <div class="branch-dashboard workflow-dashboard">
        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.dashboard-cards :columns="4" aria-label="Permits and Licenses summary">
            <x-ui.dashboard-card title="Tracked Dealership Sites" icon="building-2" tone="all"
                :value="$metrics['sites_total']" :href="route('permits-licenses.dealer-compliance.index')" />
            <x-ui.dashboard-card title="Business Permit Readiness" icon="clipboard-check" tone="review"
                :value="$metrics['sites_ready']" :href="route('permits-licenses.dealer-compliance.index', ['readiness' => 'ready'])"
                :pending="['label' => 'Blocked sites', 'count' => $metrics['sites_blocked'], 'href' => route('permits-licenses.dealer-compliance.index', ['readiness' => 'blocked'])]"
                :completed="['label' => 'Ready sites', 'count' => $metrics['sites_ready'], 'href' => route('permits-licenses.dealer-compliance.index', ['readiness' => 'ready'])]" />
            <x-ui.dashboard-card title="Company Doc Gaps" icon="clipboard-list" tone="neutral"
                :value="$metrics['company_doc_gaps']" :href="route('permits-licenses.company-documents.index', ['status' => 'gaps'])"
                hint="Active companies missing required documents." />
            <x-ui.dashboard-card-stack>
                <x-ui.dashboard-card title="Expiring Permits" icon="clock" tone="warning" :small="true"
                    :value="$metrics['expiring_total'] - $metrics['expired_total']" :href="route('permits-licenses.renewals.index', ['window' => 'expiring'])" />
                <x-ui.dashboard-card title="Expired Permits" icon="calendar" tone="danger" :small="true"
                    :value="$metrics['expired_total']" :href="route('permits-licenses.renewals.index', ['window' => 'expired'])" />
            </x-ui.dashboard-card-stack>
        </x-ui.dashboard-cards>

        @include('permits-licenses.dashboard-activity')
    </div>
</x-app-layout>
