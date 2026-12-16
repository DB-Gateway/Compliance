<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $pageTitle ?? config('app.name', 'Compliance Management System') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-favicon-dark.png') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-favicon-dark.png') }}" media="(prefers-color-scheme: light)">
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-favicon-light.png') }}" media="(prefers-color-scheme: dark)">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    @php
        $user = auth()->user();
        $userRoleLabel = $user->role_display_name;
    @endphp

    <div class="gateway-shell" id="gatewayShell">
        @include('layouts.navigation')

        <main class="gateway-main">
            <header class="gateway-topbar">
                @isset($topbarHeader)
                    <div class="gateway-topbar-leading">
                        {{ $topbarHeader }}
                    </div>
                @endisset

                @include('layouts.notifications-popup')
                <a href="{{ route('profile.edit') }}" class="gateway-user" title="Open My Profile">
                    <div class="gateway-user-avatar">
                        @if ($user->profilePhotoUrl())
                            <span style="display: none;">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                            <img src="{{ $user->profilePhotoUrl() }}" alt="{{ $user->name }}"
                                onerror="this.previousElementSibling.style.display='inline'; this.remove();">
                        @else
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        @endif
                    </div>

                    <div class="gateway-user-info">
                        <p class="gateway-user-name">{{ $user->name }}</p>
                        <p class="gateway-user-role">{{ $userRoleLabel }}</p>
                    </div>
                </a>
            </header>

            <div class="gateway-page">
                @if (\App\Services\BrowserPush::configured())
                    @include('layouts.desktop-notifications', ['isNotificationSettings' => request()->routeIs('notifications.index')])
                @endif
                {{ $slot }}
            </div>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const shell = document.getElementById('gatewayShell');
            const button = document.getElementById('sidebarCollapseButton');
            const sidebar = document.getElementById('gatewaySidebar');
            const main = shell?.querySelector('.gateway-main');
            const mobileButton = document.getElementById('mobileMenuButton');
            const mobileOverlay = document.getElementById('mobileMenuOverlay');
            const mobileViewport = window.matchMedia('(max-width: 640px)');
            const storageKey = 'gateway-cms-sidebar-collapsed';

            if (!shell || !button || !sidebar || !main || !mobileButton || !mobileOverlay) {
                return;
            }

            shell.querySelectorAll('.gateway-menu-link, .gateway-logout-button').forEach(function (link) {
                const label = link.querySelector('span:not(.gateway-menu-icon):not(.gateway-menu-chevron)')?.textContent.trim();
                if (label) {
                    link.setAttribute('aria-label', label);
                    if (!link.hasAttribute('title')) {
                        link.title = label;
                    }
                }
            });

            shell.querySelectorAll('.gateway-menu-toggle[aria-controls]').forEach(function (toggle) {
                const submenu = document.getElementById(toggle.getAttribute('aria-controls'));
                if (!submenu) return;

                toggle.addEventListener('click', function () {
                    const expanded = toggle.getAttribute('aria-expanded') === 'true';
                    toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                    submenu.hidden = expanded;
                });
            });

            let savedDesktopState = false;
            try {
                savedDesktopState = localStorage.getItem(storageKey) === 'true';
            } catch (error) {
                // Sidebar still works when browser storage is unavailable.
            }

            const applyDesktopState = function (collapsed) {
                shell.classList.toggle('is-collapsed', collapsed);
                button.setAttribute('aria-controls', 'gatewaySidebar');
                button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                button.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
                button.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            };

            const closeMobileMenu = function (restoreFocus = false) {
                const wasOpen = shell.classList.contains('is-mobile-open');
                shell.classList.remove('is-mobile-open');
                sidebar.inert = mobileViewport.matches;
                main.inert = false;
                mobileButton.setAttribute('aria-expanded', 'false');
                mobileButton.setAttribute('aria-label', 'Open navigation');
                if (restoreFocus && wasOpen) {
                    mobileButton.focus();
                }
            };

            const syncSidebar = function () {
                applyDesktopState(!mobileViewport.matches && savedDesktopState);
                if (mobileViewport.matches && sidebar.contains(document.activeElement)) {
                    mobileButton.focus();
                }
                closeMobileMenu();
            };

            window.closeMobileMenu = () => closeMobileMenu(true);

            syncSidebar();
            mobileViewport.addEventListener('change', syncSidebar);

            mobileButton.addEventListener('click', function () {
                if (shell.classList.contains('is-mobile-open')) {
                    closeMobileMenu(true);
                    return;
                }

                shell.classList.add('is-mobile-open');
                sidebar.inert = false;
                main.inert = true;
                mobileButton.setAttribute('aria-expanded', 'true');
                mobileButton.setAttribute('aria-label', 'Close navigation');
                sidebar.querySelector('.gateway-menu-link')?.focus();
            });

            mobileOverlay.tabIndex = -1;
            mobileOverlay.addEventListener('click', () => closeMobileMenu(true));
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && shell.classList.contains('is-mobile-open')) {
                    closeMobileMenu(true);
                }
            });

            button.addEventListener('click', function () {
                if (mobileViewport.matches) {
                    return;
                }

                savedDesktopState = !shell.classList.contains('is-collapsed');
                applyDesktopState(savedDesktopState);
                try {
                    localStorage.setItem(storageKey, savedDesktopState ? 'true' : 'false');
                } catch (error) {
                    // Sidebar still works when browser storage is unavailable.
                }
            });
        });
    </script>

    @if ($user->isSystemAdministrator())
        @include('admin.reset-data-dialogs')
    @endif
    @include('layouts.status-colors')
</body>

</html>
