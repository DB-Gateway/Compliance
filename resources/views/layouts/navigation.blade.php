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
                $leasesActive = request()->routeIs('dnd.dealer-development.leases.index', 'dnd.dealer-development.leases.show');
                $dealerDevActive = request()->routeIs('dnd.dealer-development.*') && ! $leasesActive;
                $dndDocumentsActive = request()->routeIs('dnd.documents.*');
            @endphp
           

            <a
                class="gateway-menu-link {{ $dealerDevActive ? 'is-active' : '' }}"
                href="{{ route('dnd.dealer-development.index') }}"
                @if ($dealerDevActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.building-2 /></span>
                <span>Dealer Development</span>
            </a>
            <a class="gateway-menu-link {{ $leasesActive ? 'is-active' : '' }}" href="{{ route('dnd.dealer-development.leases.index') }}" @if ($leasesActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.file-text /></span><span>Lease Directory</span>
            </a>
            @if ($user->isDnd())
                <a class="gateway-menu-link {{ $dndDocumentsActive ? 'is-active' : '' }}" href="{{ route('dnd.documents.index') }}" @if ($dndDocumentsActive) aria-current="page" @endif>
                    <span class="gateway-menu-icon"><x-icons.folder /></span><span>{{ \App\Http\Controllers\Dnd\DocumentsController::TITLE }}</span>
                </a>
            @endif
        @endif

        @if ($user->hasRole(\App\Models\User::ROLE_BIR))
            @php
                $birSupportingActive = request()->routeIs('bir.supporting-documents.*');
            @endphp
            

            <a
                class="gateway-menu-link {{ $birSupportingActive ? 'is-active' : '' }}"
                href="{{ route('bir.supporting-documents.index') }}"
                @if ($birSupportingActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.file-text /></span>
                <span>BIR Documents</span>
            </a>
        @endif

        @if (config('compliance.features.sales_support') && $user->isSalesSupport())
            @php
                $ltoApplicationActive = request()->routeIs('sales-support.applications.*');
                $ltoRenewalActive = request()->routeIs('sales-support.renewals.*');
                $salesDocumentsActive = request()->routeIs('sales-support.documents.*');
            @endphp
          

            <a class="gateway-menu-link {{ $ltoApplicationActive ? 'is-active' : '' }}"
                href="{{ route('sales-support.applications.index') }}"
                @if ($ltoApplicationActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.file-text /></span>
                <span>LTO Application</span>
            </a>

            <a class="gateway-menu-link {{ $ltoRenewalActive ? 'is-active' : '' }}"
                href="{{ route('sales-support.renewals.index') }}"
                @if ($ltoRenewalActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.clock /></span>
                <span>LTO Renewal</span>
            </a>

            <a class="gateway-menu-link {{ $salesDocumentsActive ? 'is-active' : '' }}"
                href="{{ route('sales-support.documents.index') }}"
                @if ($salesDocumentsActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.folder /></span>
                <span>Documents Directory</span>
            </a>
        @endif

        @if (config('compliance.features.inventory') && $user->isInventory())
            @php
                $inventoryTasksActive = request()->routeIs('inventory.tasks.*');
            @endphp

            <a class="gateway-menu-link {{ $inventoryTasksActive ? 'is-active' : '' }}"
                href="{{ route('inventory.tasks.index') }}"
                @if ($inventoryTasksActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.clipboard-list /></span>
                <span>Unsold Units</span>
            </a>
        @endif

        @if (config('compliance.features.permits_licenses', true) && $user->hasRole(\App\Models\User::ROLE_PERMITS_LICENSES, \App\Models\User::ROLE_SYSTEM_ADMIN))
            @php
                $dealerComplianceActive = request()->routeIs('permits-licenses.dealer-compliance.*', 'permits-licenses.sites.*');
                $renewalsActive = request()->routeIs('permits-licenses.renewals.*');
            @endphp
         

            <a
                class="gateway-menu-link {{ $dealerComplianceActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.dealer-compliance.index') }}"
                @if ($dealerComplianceActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.shield /></span>
                <span>Compliance</span>
            </a>

            <a
                class="gateway-menu-link {{ $renewalsActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.renewals.index') }}"
                @if ($renewalsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.clock /></span>
                <span>Permits Directory</span>
            </a>

            @if ($user->isPermitsLicenses())
                @php
                    $permitsDocumentsActive = request()->routeIs('permits-licenses.documents.*');
                @endphp
                <a
                    class="gateway-menu-link {{ $permitsDocumentsActive ? 'is-active' : '' }}"
                    href="{{ route('permits-licenses.documents.index') }}"
                    @if ($permitsDocumentsActive) aria-current="page" @endif
                >
                    <span class="gateway-menu-icon"><x-icons.folder /></span>
                    <span>Documents Directory</span>
                </a>
            @endif

        @endif

        @if (config('compliance.features.permits_licenses', true) && $user->isSystemAdministrator())
            @php
                $companyDocsActive = request()->routeIs('permits-licenses.company-documents.*', 'permits-licenses.corporate-documents.*');
            @endphp
            <a
                class="gateway-menu-link {{ $companyDocsActive ? 'is-active' : '' }}"
                href="{{ route('permits-licenses.company-documents.index') }}"
                @if ($companyDocsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.scroll-text /></span>
                <span>Documents</span>
            </a>
        @endif

       

        @if ($user->isSystemAdministrator())
            @php
                $adminDocumentsActive = request()->routeIs('admin.documents.*', 'dnd.documents.*', 'permits-licenses.documents.*', 'sales-support.documents.*');
            @endphp
            <a
                class="gateway-menu-link {{ $adminDocumentsActive ? 'is-active' : '' }}"
                href="{{ route('admin.documents.index') }}"
                @if ($adminDocumentsActive) aria-current="page" @endif
            >
                <span class="gateway-menu-icon"><x-icons.folder /></span>
                <span>Documents Directory</span>
            </a>
        @endif

        @if ($user->isSystemAdministrator())
            @php
                $areasAndBranchesActive = request()->routeIs('admin.areas-branches.*', 'admin.branches.*');
                $usersAndRolesActive = request()->routeIs('admin.users.*', 'admin.roles.*');
                $auditLogsActive = request()->routeIs('admin.audit-logs.*');
            @endphp
            <a class="gateway-menu-link {{ $areasAndBranchesActive ? 'is-active' : '' }}"
                href="{{ route('admin.areas-branches.index') }}"
                @if ($areasAndBranchesActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.map-pin /></span><span>Areas &amp; Branches</span>
            </a>

            <a class="gateway-menu-link {{ $usersAndRolesActive ? 'is-active' : '' }}" href="{{ route('admin.users.index') }}"
                @if ($usersAndRolesActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.users /></span><span>Users &amp; Roles</span>
            </a>

            <a class="gateway-menu-link {{ $auditLogsActive ? 'is-active' : '' }}"
                href="{{ route('admin.audit-logs.index') }}"
                @if ($auditLogsActive) aria-current="page" @endif>
                <span class="gateway-menu-icon"><x-icons.clipboard-list /></span><span>Audit Logs</span>
            </a>

            <button type="button" class="gateway-menu-link" data-dialog-open="verify-reset" aria-haspopup="dialog">
                <span class="gateway-menu-icon"><x-icons.database-backup /></span><span>Reset Data</span>
            </button>
        @endif

        @unless ($user->hasRole(\App\Models\User::ROLE_DND, \App\Models\User::ROLE_PERMITS_LICENSES, \App\Models\User::ROLE_BIR))
            <a class="gateway-menu-link {{ request()->routeIs('notifications.*') ? 'is-active' : '' }}" href="{{ route('notifications.index') }}">
                <span class="gateway-menu-icon"><x-icons.bell /></span><span>Notifications</span>
            </a>
        @endunless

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
