@php
    $user = auth()->user();
    $isAdmin = $user->isSystemAdministrator();
    $dashboardRoute = $isAdmin ? route('admin.dashboard') : route('dashboard');
@endphp

<button type="button" class="gateway-mobile-menu-button" id="mobileMenuButton"
    aria-label="Open navigation" aria-expanded="false" aria-controls="gatewaySidebar"><x-icons.menu /></button>
<button type="button" class="gateway-mobile-menu-overlay" id="mobileMenuOverlay"
    aria-label="Close navigation"></button>

<aside class="gateway-sidebar" id="gatewaySidebar">
    <div class="gateway-sidebar-top">
        <button type="button" class="gateway-collapse-button" id="sidebarCollapseButton"
            title="Hide or show sidebar" aria-label="Hide or show sidebar">
            <x-icons.menu />
        </button>

        <div class="gateway-brand-panel">
            <div class="gateway-brand-mark">
                <img class="gateway-logo-emblem-image" src="{{ asset('images/Gateway_logo_circle.png') }}" alt="Gateway">
            </div>
            <img class="gateway-brand-name" src="{{ asset('images/no-bg-gateway-logo.png') }}" alt="GATEWAY">
            <p class="gateway-brand-system">COMPLIANCE<br>MANAGEMENT SYSTEM</p>
        </div>
    </div>

    <nav class="gateway-menu">
        <a class="gateway-menu-link {{ request()->routeIs('dashboard', 'admin.dashboard') ? 'is-active' : '' }}" href="{{ $dashboardRoute }}">
            <span class="gateway-menu-icon"><x-icons.house /></span><span>Dashboard</span>
        </a>

        <span class="gateway-menu-label">COMPLIANCE</span>

        <a class="gateway-menu-link {{ request()->routeIs('compliance.*') ? 'is-active' : '' }}" href="{{ route('compliance.index') }}">
            <span class="gateway-menu-icon"><x-icons.clipboard-list /></span><span>Compliance Hub</span>
        </a>

        @unless ($isAdmin)
            <a class="gateway-menu-link {{ request()->routeIs('dealer-network.*') ? 'is-active' : '' }}" href="{{ route('dealer-network.index') }}">
                <span class="gateway-menu-icon"><x-icons.map-pin /></span><span>Dealer Network</span>
            </a>
        @endunless

        @if ($isAdmin)
            <span class="gateway-menu-label">ADMINISTRATION</span>

            <a class="gateway-menu-link {{ request()->routeIs('admin.areas-branches.*', 'admin.branches.*') ? 'is-active' : '' }}"
                href="{{ route('admin.areas-branches.index') }}">
                <span class="gateway-menu-icon"><x-icons.map-pin /></span>
                <span>Areas &amp; Branches</span>
            </a>

            <a class="gateway-menu-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}"
                href="{{ route('admin.users.index') }}">
                <span class="gateway-menu-icon"><x-icons.users /></span>
                <span>User Management</span>
            </a>

            <a class="gateway-menu-link {{ request()->routeIs('admin.roles.*') ? 'is-active' : '' }}"
                href="{{ route('admin.roles.index') }}">
                <span class="gateway-menu-icon"><x-icons.shield /></span>
                <span>Role Management</span>
            </a>

            <a class="gateway-menu-link {{ request()->routeIs('admin.audit-logs.*') ? 'is-active' : '' }}"
                href="{{ route('admin.audit-logs.index') }}">
                <span class="gateway-menu-icon"><x-icons.scroll-text /></span>
                <span>Audit Logs</span>
            </a>

            <a class="gateway-menu-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}"
                href="{{ route('admin.settings.index') }}">
                <span class="gateway-menu-icon"><x-icons.settings /></span>
                <span>System Settings</span>
            </a>

            <button type="button" class="gateway-menu-link gateway-reset-db-btn" id="openResetDbModalBtn" onclick="openResetDatabaseModal()" title="Reset Database">
                <span class="gateway-menu-icon gateway-reset-db-icon"><x-icons.database-backup /></span>
                <span>Reset Database</span>
            </button>
        @endif

        <span class="gateway-menu-label">ACCOUNT</span>

        <a class="gateway-menu-link {{ request()->routeIs('notifications.*') ? 'is-active' : '' }}" href="{{ route('notifications.index') }}">
            <span class="gateway-menu-icon"><x-icons.bell /></span><span>Notifications</span>
        </a>

        <a class="gateway-menu-link {{ request()->routeIs('profile.*') ? 'is-active' : '' }}" href="{{ route('profile.edit') }}">
            <span class="gateway-menu-icon"><x-icons.user-round /></span><span>My Profile</span>
        </a>
    </nav>

    <div class="gateway-sidebar-bottom">
        <div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="gateway-logout-button" title="Log Out" aria-label="Log Out">
                    <span class="gateway-menu-icon"><x-icons.log-out /></span>
                    <span>Log Out</span>
                </button>
            </form>
        </div>
    </div>
</aside>
