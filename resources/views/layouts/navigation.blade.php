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

    <nav class="gateway-menu" aria-label="Main">
        @php
            $dashboardRoute = $user->isSystemAdministrator() ? 'admin.dashboard' : 'dashboard';
            $dashboardActive = request()->routeIs($dashboardRoute);
        @endphp

        <a class="gateway-menu-link {{ $dashboardActive ? 'is-active' : '' }}" href="{{ route($dashboardRoute) }}"
            @if ($dashboardActive) aria-current="page" @endif>
            <span class="gateway-menu-icon"><x-icons.house /></span><span>Dashboard</span>
        </a>

        @if ($user->hasRole(\App\Models\User::ROLE_DND, \App\Models\User::ROLE_SYSTEM_ADMIN))
            @php
                $dealerDevActive = request()->routeIs('dnd.dealer-development.*');
            @endphp
            <span class="gateway-menu-label">DND</span>

            <a
                class="gateway-menu-link {{ $dealerDevActive ? 'is-active' : '' }}"
                href="{{ route('dnd.dealer-development.index') }}"
                @if ($dealerDevActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.building-2 /></span>
                <span>Dealer Development</span>
            </a>
        @endif

        @if (config('compliance.features.permits_licenses', true) && $user->hasRole(\App\Models\User::ROLE_PERMITS_LICENSES, \App\Models\User::ROLE_SYSTEM_ADMIN))
            @php
                $sitePermitsActive = request()->routeIs('permits-licenses.sites.*');
                $corporateDocsActive = request()->routeIs('permits-licenses.corporate-documents.*');
            @endphp
            <span class="gateway-menu-label">PERMITS &amp; LICENSES</span>

            <a
                class="gateway-menu-link {{ $sitePermitsActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.sites.index') }}"
                @if ($sitePermitsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.shield /></span>
                <span>Site Permits</span>
            </a>

            <a
                class="gateway-menu-link {{ $corporateDocsActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.corporate-documents.index') }}"
                @if ($corporateDocsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.scroll-text /></span>
                <span>Corporate Documents</span>
            </a>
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
