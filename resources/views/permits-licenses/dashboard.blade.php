@use('App\Services\PermitsLicenses\PermitDocumentRequests')

@php
    $documentRequestUrl = fn (string $type) => route('permits-licenses.dealer-compliance.index', ['document_request' => $type]);
    $permitStatusUrl = fn (string $status) => route('permits-licenses.dealer-compliance.index', ['status' => $status]);
    $businessPermitUrl = fn (?string $status = null) => route('permits-licenses.dealer-compliance.index', [
        'stage' => 'business-permit',
        'status' => $status,
    ]);
    $documentSubstats = collect(PermitDocumentRequests::TYPES)->map(fn (string $label, string $type) => [
        'label' => $label,
        'count' => $documentRequestCounts[$type],
        'href' => $documentRequestUrl($type),
    ])->values()->all();
@endphp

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

        <x-ui.dashboard-cards :columns="4" aria-label="Permits and Licenses summary">
            <x-ui.dashboard-card title="Permits" icon="clipboard-check" tone="review"
                :href="route('permits-licenses.dealer-compliance.index')"
                :pending="['count' => $permitStatusCounts['not_started'], 'href' => $permitStatusUrl('not_started')]"
                :completed="['count' => $permitStatusCounts['completed'], 'href' => $permitStatusUrl('completed')]" />
            <x-ui.dashboard-card title="Business Permit" icon="file-text" tone="neutral"
                :href="$businessPermitUrl()"
                :pending="['count' => $businessPermitStatusCounts['pending'], 'href' => $businessPermitUrl('pending')]"
                :completed="['count' => $businessPermitStatusCounts['completed'], 'href' => $businessPermitUrl('completed')]" />
            <x-ui.dashboard-card title="Renewal" icon="calendar" tone="warning"
                :href="route('permits-licenses.renewals.index')"
                :substats="[
                    ['label' => 'Expiring permits', 'count' => $metrics['expiring_total'] - $metrics['expired_total'], 'href' => route('permits-licenses.renewals.index', ['window' => 'expiring'])],
                    ['label' => 'Due permits', 'count' => $metrics['expired_total'], 'href' => route('permits-licenses.renewals.index', ['window' => 'expired'])],
                ]" />
            <x-ui.dashboard-card title="Document Request" icon="clipboard-list" tone="neutral"
                :substats="$documentSubstats" :href="$documentRequestUrl('all')" />
        </x-ui.dashboard-cards>

        @include('permits-licenses.dashboard-activity')
    </div>
</x-app-layout>
