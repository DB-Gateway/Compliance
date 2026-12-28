@php
    $documentRequestUrl = fn (string $type) => route('permits-licenses.dealer-compliance.index', ['document_request' => $type]);
    $permitStatusUrl = fn (string $status) => route('permits-licenses.dealer-compliance.index', ['status' => $status]);
    $documentSubstat = fn (string $type, string $label, string $state) => [
        'label' => $label, 'count' => $documentRequestCounts[$type],
        'href' => $documentRequestUrl($type), 'state' => $state,
    ];
    $receivedSubstats = [
        ['label' => 'Pending', 'count' => $documentRequestCounts['received'] + $documentRequestCounts['lto_received'], 'href' => $documentRequestUrl('submit_pending'), 'state' => 'pending'],
        ['label' => 'Completed', 'count' => $completedDocumentRequestCounts['received'], 'href' => $documentRequestUrl('received_completed'), 'state' => 'completed'],
    ];
    $sentSubstats = [$documentSubstat('sent', 'Pending', 'pending'),
        ['label' => 'Completed', 'count' => $completedDocumentRequestCounts['sent'], 'href' => $documentRequestUrl('sent_completed'), 'state' => 'completed']];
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
            <x-ui.dashboard-card title="Compliance" icon="clipboard-check" tone="review"
                :href="route('permits-licenses.dealer-compliance.index')"
                :pending="['count' => $permitStatusCounts['not_started'] + $permitStatusCounts['pending'], 'href' => $permitStatusUrl('incomplete')]"
                :completed="['count' => $permitStatusCounts['completed'], 'href' => $permitStatusUrl('completed')]" />
            <x-ui.dashboard-card title="Permits Directory" icon="calendar" tone="warning"
                :href="route('permits-licenses.renewals.index')"
                :substats="[
                    ['label' => 'Active', 'count' => $metrics['active_total'] ?? 0, 'href' => route('permits-licenses.renewals.index', ['window' => 'valid']), 'state' => 'completed', 'icon' => 'circle-check'],
                    ['label' => 'Expiring', 'count' => $metrics['expiring_total'] - $metrics['expired_total'], 'href' => route('permits-licenses.renewals.index', ['window' => 'expiring']), 'state' => 'pending', 'icon' => 'clock'],
                    ['label' => 'Expired', 'count' => $metrics['expired_total'], 'href' => route('permits-licenses.renewals.index', ['window' => 'expired']), 'state' => 'danger', 'icon' => 'triangle-alert'],
                ]" />
            <x-ui.dashboard-card title="Submit Documents" icon="send" tone="current"
                :substats="$receivedSubstats" />
            <x-ui.dashboard-card title="Receive Documents" icon="download" tone="request"
                :substats="$sentSubstats" :href="$documentRequestUrl('sent')" />
        </x-ui.dashboard-cards>

        @include('permits-licenses.dashboard-activity')
    </div>
</x-app-layout>
