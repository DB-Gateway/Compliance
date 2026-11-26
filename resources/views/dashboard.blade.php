<x-app-layout :page-title="$pageTitle">
    @php
        $isAdmin = $user->isSystemAdministrator();
        $branchDirectoryUrl = route($isAdmin ? 'admin.areas-branches.index' : 'dealer-network.index');
    @endphp

    <div class="dashboard-page">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
            <div>
                <h1 style="margin: 0; font-size: 1.5rem; font-weight: 800; color: var(--ui-ink-strong, #0b2447);">{{ $pageTitle }}</h1>
            </div>

            <div class="dashboard-access-badge">
                @if ($isAdmin)
                    <x-icons.shield width="15" height="15" />
                @else
                    <x-icons.map-pin width="15" height="15" />
                @endif
                <span>{{ $user->access_scope_label }}</span>
            </div>
        </div>

        @if (session('success'))
            <div style="margin-bottom: 14px;">
                <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
            </div>
        @endif

        @if (session('database_reset_error'))
            <div style="margin-bottom: 14px;">
                <x-ui.alert variant="error">{{ session('database_reset_error') }}</x-ui.alert>
            </div>
        @elseif (session('database_reset_warning'))
            <div style="margin-bottom: 14px;">
                <x-ui.alert variant="warning">{{ session('database_reset_warning') }}</x-ui.alert>
            </div>
        @endif

        <section class="dashboard-metric-grid" aria-label="Compliance overview metrics">
            <a class="dashboard-metric-card metric-open" href="{{ route('compliance.index') }}">
                <div class="metric-heading">
                    <span class="metric-icon" aria-hidden="true"><x-icons.inbox width="16" height="16" /></span>
                    <span class="metric-label">Open Audits</span>
                </div>
                <div class="metric-value">{{ $metrics['open'] }}</div>
            </a>

            <a class="dashboard-metric-card metric-progress" href="{{ route('compliance.index') }}">
                <div class="metric-heading">
                    <span class="metric-icon" aria-hidden="true"><x-icons.clock width="16" height="16" /></span>
                    <span class="metric-label">In Progress</span>
                </div>
                <div class="metric-value">{{ $metrics['in_progress'] }}</div>
            </a>

            <a class="dashboard-metric-card metric-resolved" href="{{ route('compliance.index') }}">
                <div class="metric-heading">
                    <span class="metric-icon" aria-hidden="true"><x-icons.circle-check width="16" height="16" /></span>
                    <span class="metric-label">Compliant</span>
                </div>
                <div class="metric-value">{{ $metrics['compliant'] }}</div>
            </a>

            <a class="dashboard-metric-card metric-closed" href="{{ $branchDirectoryUrl }}">
                <div class="metric-heading">
                    <span class="metric-icon" aria-hidden="true"><x-icons.map-pin width="16" height="16" /></span>
                    <span class="metric-label">Active Branches</span>
                </div>
                <div class="metric-value">{{ $networkSummary['branches'] }}</div>
            </a>

            <a class="dashboard-metric-card metric-overdue" href="{{ route('compliance.index') }}">
                <div class="metric-heading">
                    <span class="metric-icon" aria-hidden="true"><x-icons.triangle-alert width="16" height="16" /></span>
                    <span class="metric-label">Overdue Items</span>
                </div>
                <div class="metric-value">{{ $metrics['overdue'] }}</div>
            </a>
        </section>

        <section class="dashboard-content-grid">
            <x-ui.panel title="Recent Compliance Activity" :flush="true">
                <x-slot:actions>
                    <a class="dashboard-panel-action" href="{{ route('compliance.index') }}">
                        <span>Open Compliance Hub</span>
                        <x-icons.arrow-right width="14" height="14" />
                    </a>
                </x-slot:actions>

                <div class="dashboard-empty">
                    Compliance workflows are ready for configuration. Once business rules and audit modules are enabled, activity will appear here.
                </div>
            </x-ui.panel>

            <div style="display: grid; gap: 16px; align-content: start;">
                <x-ui.panel title="Quick Links">
                    <div class="quick-links" style="padding: 0;">
                        <a class="quick-link" href="{{ route('compliance.index') }}">
                            <span class="quick-link-icon"><x-icons.clipboard-list width="16" height="16" /></span>
                            <span>Compliance Hub</span>
                            <x-icons.chevron-right width="15" height="15" class="quick-link-chevron" />
                        </a>

                        <a class="quick-link" href="{{ $branchDirectoryUrl }}">
                            <span class="quick-link-icon"><x-icons.map-pin width="16" height="16" /></span>
                            <span>{{ $isAdmin ? 'Areas & Branches' : 'Dealer Network' }} ({{ $networkSummary['branches'] }})</span>
                            <x-icons.chevron-right width="15" height="15" class="quick-link-chevron" />
                        </a>

                        @if ($isAdmin)
                            <a class="quick-link" href="{{ route('admin.users.index') }}">
                                <span class="quick-link-icon"><x-icons.users width="16" height="16" /></span>
                                <span>User Management ({{ $networkSummary['active_users'] }})</span>
                                <x-icons.chevron-right width="15" height="15" class="quick-link-chevron" />
                            </a>

                            <a class="quick-link" href="{{ route('admin.settings.index') }}">
                                <span class="quick-link-icon"><x-icons.settings width="16" height="16" /></span>
                                <span>System Settings</span>
                                <x-icons.chevron-right width="15" height="15" class="quick-link-chevron" />
                            </a>
                        @endif

                        <a class="quick-link" href="{{ route('profile.edit') }}">
                            <span class="quick-link-icon"><x-icons.user-round width="16" height="16" /></span>
                            <span>My Profile</span>
                            <x-icons.chevron-right width="15" height="15" class="quick-link-chevron" />
                        </a>
                    </div>
                </x-ui.panel>

                <x-ui.panel title="Module Readiness">
                    <div style="display: grid; gap: 10px;">
                        @foreach ($plannedFeatures as $feature)
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 13px;">
                                <span style="color: var(--ui-ink); font-weight: 600;">{{ $feature['label'] }}</span>
                                <x-ui.badge :variant="$feature['enabled'] ? 'resolved' : 'pending'" :dot="true">
                                    {{ $feature['enabled'] ? 'Active' : 'Pending Rules' }}
                                </x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                </x-ui.panel>
            </div>
        </section>
    </div>
</x-app-layout>
