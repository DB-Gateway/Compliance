<x-app-layout :page-title="$pageTitle">
    <div style="max-width: 1120px; margin: 0 auto; display: grid; gap: 18px;">
        <x-ui.page-header
            eyebrow="ACCOUNT"
            title="Notifications"
        >
            <x-slot:actions>
                <form method="POST" action="{{ route('notifications.read') }}">
                    @csrf
                    <x-ui.button type="submit" variant="secondary" :disabled="$notifications->isEmpty()">
                        Mark All Read
                    </x-ui.button>
                </form>
            </x-slot:actions>
        </x-ui.page-header>

        @if (session('status'))
            <x-ui.alert variant="success">{{ session('status') }}</x-ui.alert>
        @endif

        <x-ui.panel title="Compliance Alerts">
            <x-slot:icon><x-icons.bell width="17" height="17" /></x-slot:icon>

            <div class="dashboard-empty">
                @if ($workflowNotificationsEnabled)
                    You are all caught up. No compliance notifications yet.
                @else
                    No notifications yet. Automated compliance alerts will appear here once workflow notification rules are activated.
                @endif
            </div>
        </x-ui.panel>
    </div>
</x-app-layout>
