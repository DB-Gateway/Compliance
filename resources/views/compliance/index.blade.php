<x-app-layout :page-title="$pageTitle">
    <div style="max-width: 1400px; margin: 0 auto; display: grid; gap: 16px;">
        <x-ui.page-header class="mb-0"
            eyebrow="COMPLIANCE WORKSPACE"
            title="Compliance Hub"
        >
            <x-slot:actions>
                <x-ui.button :href="route($user->isSystemAdministrator() ? 'admin.areas-branches.index' : 'dealer-network.index')" variant="secondary">
                    <x-slot:icon><x-icons.map-pin width="15" height="15" /></x-slot:icon>
                    <span>{{ $user->isSystemAdministrator() ? 'Areas & Branches' : 'Dealer Network' }}</span>
                </x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.alert variant="info" title="Business Rules Shell Ready">
            The GW-CMS application shell, Gateway design system, authentication flows, and organization master data are active.
            Compliance modules below are gated in <code>config/compliance.php</code> pending domain business rules.
        </x-ui.alert>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 290px), 1fr)); gap: 16px;">
            @foreach ($modules as $module)
                <x-ui.panel :title="$module['title']">
                    <x-slot:actions>
                        <x-ui.badge :variant="$module['enabled'] ? 'resolved' : 'pending'" :dot="true">
                            {{ $module['enabled'] ? 'Enabled' : 'Pending Rules' }}
                        </x-ui.badge>
                    </x-slot:actions>

                    <p style="margin: 0; color: var(--ui-ink-muted); font-size: 13px; line-height: 1.55;">
                        {{ $module['description'] }}
                    </p>
                </x-ui.panel>
            @endforeach
        </div>
    </div>
</x-app-layout>
