@php
    $documentRequestUrl = fn (string $type) => route('permits-licenses.dealer-compliance.index', ['document_request' => $type]);
    $permitStatusUrl = fn (string $status) => route('permits-licenses.dealer-compliance.index', ['status' => $status]);
    $businessPermitUrl = fn (?string $status = null) => route('permits-licenses.dealer-compliance.index', [
        'stage' => 'business-permit',
        'status' => $status,
    ]);
    $documentSubstat = fn (string $type, string $label, string $state) => [
        'label' => $label, 'count' => $documentRequestCounts[$type],
        'href' => $documentRequestUrl($type), 'state' => $state,
    ];
    $receivedSubstats = [
        $documentSubstat('received', 'From DND', 'current'),
        $documentSubstat('lto_received', 'From Sales Support', 'current'),
        ['label' => 'Completed', 'count' => $completedDocumentRequestCounts['received'], 'href' => $documentRequestUrl('received_completed'), 'state' => 'completed'],
    ];
    $sentSubstats = [$documentSubstat('sent', 'To DND', 'review'),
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

        <x-ui.dashboard-cards :columns="5" aria-label="Permits and Licenses summary">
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
            <x-ui.dashboard-card title="Received requests" icon="download" tone="current"
                :substats="$receivedSubstats" />
            <x-ui.dashboard-card title="Sent Requests" icon="send" tone="request"
                :substats="$sentSubstats" :href="$documentRequestUrl('sent')" />
        </x-ui.dashboard-cards>

        @include('permits-licenses.dashboard-activity')
    </div>
</x-app-layout>
