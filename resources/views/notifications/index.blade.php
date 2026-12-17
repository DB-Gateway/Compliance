<x-app-layout :page-title="$pageTitle">
    <div style="max-width: 1120px; margin: 0 auto; display: grid; gap: 16px;">
        <x-ui.page-header class="mb-0"
            eyebrow="ACCOUNT"
            title="Notifications"
        >
            <x-slot:actions>
                <form method="POST" action="{{ route('notifications.read') }}">
                    @csrf
                    <x-ui.button type="submit" variant="secondary" :disabled="($unreadCount ?? 0) === 0">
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

            @if ($canFilterUnread)
                <nav aria-label="Notification filter" class="mb-3 flex gap-2">
                    <x-ui.button :href="route('notifications.index')" :variant="$unreadOnly ? 'secondary' : 'primary'" size="sm">All notifications</x-ui.button>
                    <x-ui.button :href="route('notifications.index', ['unread' => 1])" :variant="$unreadOnly ? 'primary' : 'secondary'" size="sm">Unread</x-ui.button>
                </nav>
            @endif

            @if ($notifications->isEmpty())
                <div class="dashboard-empty">
                    @if ($workflowNotificationsEnabled)
                        You are all caught up. No compliance notifications yet.
                    @else
                        No notifications yet. Automated compliance alerts will appear here once workflow notification rules are activated.
                    @endif
                </div>
            @else
                <ul class="divide-y divide-[var(--ui-divider)]">
                    @foreach ($notifications as $item)
                        <li class="flex flex-wrap items-start justify-between gap-3 py-3 {{ $item['is_unread'] ? 'bg-[var(--ui-cobalt-soft)]/40 -mx-5 px-5' : '' }}">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :variant="$item['severity'] === 'danger' ? 'danger' : ($item['severity'] === 'warning' ? 'in-progress' : 'info')" size="sm" :dot="$item['is_unread']">
                                        {{ $item['is_unread'] ? 'Unread' : 'Read' }}
                                    </x-ui.badge>
                                    <span class="font-semibold text-[var(--ui-ink-strong)]">{{ $item['title'] }}</span>
                                    <time datetime="{{ $item['created_at_iso'] }}" title="{{ $item['created_at_human'] }}" class="text-xs text-[var(--ui-ink-subtle)]">{{ $item['created_at_relative'] }}</time>
                                </div>
                                <p class="mt-1 text-sm text-[var(--ui-ink-muted)]">{{ $item['message'] }}</p>
                                @if (filled($item['dealer_name']))
                                    <p class="mt-0.5 text-xs text-[var(--ui-ink-muted)]"><span class="font-semibold">{{ $item['category'] }}</span> · {{ $item['dealer_name'] }}</p>
                                @endif
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <form method="POST" action="{{ route('notifications.item-read', $item['id']) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="{{ $item['is_unread'] ? 'primary' : 'secondary' }}" size="sm">
                                        Open Record
                                    </x-ui.button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
        @if ($pages?->hasPages())
            {{ $pages->links() }}
        @endif
    </div>
</x-app-layout>
