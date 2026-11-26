<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $pageTitle ?? config('app.name', 'Compliance Management System') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-logo.png') }}">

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

    @if (auth()->check() && auth()->user()->isSystemAdministrator())
        <x-ui.dialog
            id="gwResetDatabaseModal"
            eyebrow="DATABASE ADMINISTRATION"
            title="Reset System Database"
            size="sm"
            variant="danger"
            :open="$errors->has('reset_password') || (bool) session('open_reset_db_modal')"
        >
            <x-slot:icon>
                <x-icons.triangle-alert width="20" height="20" />
            </x-slot:icon>

            <form method="POST" action="{{ route('admin.database.reset') }}" id="gwResetDatabaseForm">
                @csrf

                <x-ui.alert variant="warning" title="Clear Compliance Files">
                    Pause application writes before starting. This permanently removes files from the compliance attachments, records, evidence, and exports folders.
                </x-ui.alert>

                <p class="gw-modal-description">
                    Audit history, user accounts, and master data are preserved. Enter your current administrator password to confirm.
                </p>

                <x-ui.field label="Administrator Password" for="gw_admin_password" name="reset_password" :required="true">
                    <div class="gw-modal-input-wrap">
                        <x-ui.input
                            type="password"
                            id="gw_admin_password"
                            name="password"
                            error-bag="default"
                            :invalid="$errors->has('reset_password')"
                            required
                            placeholder="Enter administrator password"
                            autocomplete="current-password"
                            style="padding-right: 42px;"
                        />
                        <button type="button" class="gw-modal-pwd-toggle" id="toggleResetPwdBtn" aria-label="Toggle password visibility" tabindex="-1">
                            <span data-pwd-eye><x-icons.eye width="16" height="16" /></span>
                            <span data-pwd-eye-off hidden><x-icons.eye-off width="16" height="16" /></span>
                        </button>
                    </div>
                </x-ui.field>

                <div class="ui-dialog-footer" style="margin: 18px -22px -18px;">
                    <x-ui.button type="button" variant="secondary" id="cancelGwResetModalBtn" data-dialog-close>
                        Cancel
                    </x-ui.button>
                    <x-ui.button type="submit" variant="danger" id="submitGwResetModalBtn">
                        <x-slot:icon><x-icons.database-backup width="16" height="16" /></x-slot:icon>
                        <span>Confirm &amp; Reset Database</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.dialog>

        <script>
            function openResetDatabaseModal() {
                const modal = document.getElementById('gwResetDatabaseModal');
                if (!modal) return;
                if (typeof window.closeMobileMenu === 'function') {
                    window.closeMobileMenu();
                }
                if (typeof modal.showModal === 'function' && !modal.open) {
                    modal.showModal();
                } else {
                    modal.setAttribute('open', 'open');
                }
                const pwdInput = document.getElementById('gw_admin_password');
                if (pwdInput) {
                    setTimeout(function () { pwdInput.focus(); }, 60);
                }
            }

            document.addEventListener('DOMContentLoaded', function () {
                const modal = document.getElementById('gwResetDatabaseModal');
                const togglePwdBtn = document.getElementById('toggleResetPwdBtn');
                const pwdInput = document.getElementById('gw_admin_password');
                const form = document.getElementById('gwResetDatabaseForm');
                const submitBtn = document.getElementById('submitGwResetModalBtn');

                if (modal) {
                    modal.addEventListener('close', function () {
                        if (pwdInput) { pwdInput.value = ''; }
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.dataset.submitting = 'false';
                        }
                    });
                }

                if (togglePwdBtn && pwdInput) {
                    togglePwdBtn.addEventListener('click', function () {
                        const isPwd = pwdInput.type === 'password';
                        pwdInput.type = isPwd ? 'text' : 'password';
                        const eye = togglePwdBtn.querySelector('[data-pwd-eye]');
                        const eyeOff = togglePwdBtn.querySelector('[data-pwd-eye-off]');
                        if (eye) eye.hidden = isPwd;
                        if (eyeOff) eyeOff.hidden = !isPwd;
                    });
                }

                if (form && submitBtn) {
                    form.addEventListener('submit', function () {
                        submitBtn.disabled = true;
                    });
                }
            });
        </script>
    @endif
    @include('layouts.status-colors')
</body>

</html>
