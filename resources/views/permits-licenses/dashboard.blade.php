<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Permits &amp; Licenses Dashboard</h1>
    </x-slot:topbar-header>

    <div class="grid gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.dashboard-cards :columns="4" aria-label="Permits and Licenses summary">
            <x-ui.dashboard-card
                title="Tracked Dealership Sites"
                :href="route('permits-licenses.sites.index')"
                icon="building-2"
                tone="request"
                :pending="[
                    'label' => 'Blocked',
                    'count' => $metrics['sites_blocked'],
                    'href' => route('permits-licenses.sites.index', ['readiness' => 'blocked']),
                ]"
                :completed="[
                    'label' => 'Gate Ready',
                    'count' => $metrics['sites_ready'],
                    'href' => route('permits-licenses.sites.index', ['readiness' => 'ready']),
                ]"
            />

            <x-ui.dashboard-card
                title="Expiring / Expired Permits"
                :href="route('permits-licenses.sites.index', ['readiness' => 'expiring'])"
                :value="$metrics['expiring_total']"
                hint="2-month renewal window (6 months for PCO)"
                icon="clock"
                :tone="$metrics['expiring_total'] > 0 ? 'danger' : 'completed'"
            />

            <x-ui.dashboard-card
                title="Pending Address Reviews"
                :href="route('permits-licenses.sites.index', ['readiness' => 'address_pending'])"
                :value="$metrics['address_pending_total']"
                hint="Material lease-vs-permit discrepancies"
                icon="map-pin"
                :tone="$metrics['address_pending_total'] > 0 ? 'warning' : 'completed'"
            />

            <x-ui.dashboard-card-stack>
                <x-ui.dashboard-card
                    title="Active BP Applications"
                    :href="route('permits-licenses.sites.index')"
                    :value="$metrics['active_applications']"
                    icon="clipboard-check"
                    tone="progress"
                    :small="true"
                />
                <x-ui.dashboard-card
                    title="Issued Pending Receipt / CTC"
                    :href="route('permits-licenses.sites.index')"
                    :value="$metrics['issued_pending_post']"
                    icon="scroll-text"
                    tone="all"
                    :small="true"
                />
                <x-ui.dashboard-card
                    title="Company Doc Gaps"
                    :href="route('permits-licenses.company-documents.index', ['status' => 'gaps'])"
                    :value="$metrics['company_doc_gaps']"
                    icon="scroll-text"
                    tone="warning"
                    :small="true"
                />
            </x-ui.dashboard-card-stack>
        </x-ui.dashboard-cards>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.panel title="Upcoming & Expired Renewals" subtitle="Permits within reminder windows (Asia/Manila)">
                <x-slot:icon><x-icons.clock width="17" height="17" /></x-slot:icon>
                <x-slot:actions>
                    <x-ui.button :href="route('permits-licenses.sites.index', ['readiness' => 'expiring'])" variant="secondary" size="sm">
                        View All Sites
                    </x-ui.button>
                </x-slot:actions>

                @if ($expiringItems->isEmpty())
                    <p class="text-sm text-[var(--ui-ink-muted)]">No permits are expired or inside their renewal reminder window.</p>
                @else
                    <div class="divide-y divide-[var(--ui-divider)]">
                        @foreach ($expiringItems as $item)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <div class="min-w-0">
                                    <p class="font-semibold text-[var(--ui-ink-strong)]">{{ $item['site']->operating_name }}</p>
                                    <p class="text-xs text-[var(--ui-ink-muted)]">
                                        {{ $item['label'] }} · {{ $item['number'] ?: 'No number' }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <x-ui.badge :variant="$item['is_expired'] ? 'danger' : 'in-progress'" size="sm">
                                        {{ $item['is_expired'] ? 'Expired' : 'Due' }} {{ $item['expiry_date']->format('M d, Y') }}
                                    </x-ui.badge>
                                    <x-ui.button :href="$item['url']" variant="secondary" size="sm">Open</x-ui.button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.panel>

            <x-ui.panel title="Material Address Discrepancies" subtitle="Permits held Pending until confirmed or replaced">
                <x-slot:icon><x-icons.map-pin width="17" height="17" /></x-slot:icon>
                <x-slot:actions>
                    <x-ui.button :href="route('permits-licenses.corporate-documents.index')" variant="secondary" size="sm">
                        Corporate Docs ({{ $metrics['companies_total'] }})
                    </x-ui.button>
                </x-slot:actions>

                @if ($addressPendingItems->isEmpty())
                    <p class="text-sm text-[var(--ui-ink-muted)]">No permits currently have pending material address discrepancies.</p>
                @else
                    <div class="divide-y divide-[var(--ui-divider)]">
                        @foreach ($addressPendingItems as $row)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <div class="min-w-0">
                                    <p class="font-semibold text-[var(--ui-ink-strong)]">{{ $row['site']->operating_name }}</p>
                                    <p class="text-xs text-[var(--ui-ink-muted)]">{{ $row['permit']->typeLabel() }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <x-ui.badge variant="danger" size="sm">Pending Review</x-ui.badge>
                                    <x-ui.button :href="route('permits-licenses.sites.show', $row['site'])" variant="secondary" size="sm">Review</x-ui.button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.panel>
        </div>
    </div>
</x-app-layout>
