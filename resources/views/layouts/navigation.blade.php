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
            $dashboardActive = request()->routeIs($dashboardRoute)
                || ($user->isPermitsLicenses() && request()->routeIs('permits-licenses.dashboard'));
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

        @if ($user->hasRole(\App\Models\User::ROLE_BIR, \App\Models\User::ROLE_SYSTEM_ADMIN))
            @php
                $birSupportingActive = request()->routeIs('bir.supporting-documents.*');
            @endphp
            <span class="gateway-menu-label">BIR</span>

            <a
                class="gateway-menu-link {{ $birSupportingActive ? 'is-active' : '' }}"
                href="{{ route('bir.supporting-documents.index') }}"
                @if ($birSupportingActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.file-text /></span>
                <span>Supporting Documents</span>
            </a>
        @endif

        @if (config('compliance.features.permits_licenses', true) && $user->hasRole(\App\Models\User::ROLE_PERMITS_LICENSES, \App\Models\User::ROLE_SYSTEM_ADMIN))
            @php
                $permitsDashboardActive = request()->routeIs('permits-licenses.dashboard');
                $dealerComplianceActive = request()->routeIs('permits-licenses.dealer-compliance.*', 'permits-licenses.sites.*');
                $renewalsActive = request()->routeIs('permits-licenses.renewals.*');
            @endphp
            <span class="gateway-menu-label">PERMITS &amp; LICENSES</span>

            @if ($user->isSystemAdministrator())
                <a
                    class="gateway-menu-link {{ $permitsDashboardActive ? 'is-active' : '' }}"
                    href="{{ route('permits-licenses.dashboard') }}"
                    @if ($permitsDashboardActive) aria-current="page" @endif
                >
                    <span class="gateway-menu-icon"><x-icons.house /></span>
                    <span>Permits Dashboard</span>
                </a>
            @endif

            <a
                class="gateway-menu-link {{ $dealerComplianceActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.dealer-compliance.index') }}"
                @if ($dealerComplianceActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.shield /></span>
                <span>Permits</span>
            </a>

            <a
                class="gateway-menu-link {{ $renewalsActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.renewals.index') }}"
                @if ($renewalsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.clock /></span>
                <span>Renewals</span>
            </a>

        @endif

        @if (config('compliance.features.permits_licenses', true) && $user->hasRole(\App\Models\User::ROLE_DND, \App\Models\User::ROLE_PERMITS_LICENSES, \App\Models\User::ROLE_SYSTEM_ADMIN))
            @php
                $companyDocsActive = request()->routeIs('permits-licenses.company-documents.*', 'permits-licenses.corporate-documents.*');
            @endphp
            <a
                class="gateway-menu-link {{ $companyDocsActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.company-documents.index') }}"
                @if ($companyDocsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.scroll-text /></span>
                <span>Company Documents</span>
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
