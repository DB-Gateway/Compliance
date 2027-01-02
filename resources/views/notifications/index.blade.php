@php
    $sharedQuery = array_filter([
        'search' => $filters['search'] ?: null,
        'category' => $filters['category'] ?: null,
        'received' => $filters['received'] ?: null,
        'received_from' => $filters['received_from'] ?: null,
        'received_to' => $filters['received_to'] ?: null,
    ]);
    $statusTabs = [
        ['key' => 'all', 'label' => 'All', 'count' => $totalCount, 'href' => route('notifications.index', $sharedQuery)],
        ['key' => 'unread', 'label' => 'Unread', 'count' => $unreadCount, 'href' => route('notifications.index', ['unread' => 1] + $sharedQuery)],
        ['key' => 'read', 'label' => 'Read', 'count' => $readCount, 'href' => route('notifications.index', ['status' => 'read'] + $sharedQuery)],
    ];
    $groupedNotifications = $notifications->groupBy('group_label');
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Notifications</h1>
    </x-slot:topbar-header>

    <div class="mx-auto grid max-w-[1120px] gap-4">
        {{-- Compact page summary + primary action --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm text-[var(--ui-ink-muted)]">
                    @if ($unreadCount > 0)
                        <span class="font-semibold text-[var(--ui-ink-strong)]">{{ number_format($unreadCount) }}</span>
                        unread {{ \Illuminate\Support\Str::plural('notification', $unreadCount) }}
                        <span class="text-[var(--ui-ink-subtle)]">· {{ number_format($totalCount) }} total</span>
                    @else
                        All caught up <span class="text-[var(--ui-ink-subtle)]">· {{ number_format($totalCount) }} total</span>
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('notifications.read') }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" size="sm" :disabled="$unreadCount === 0">
                    <x-slot:icon><x-icons.check width="14" height="14" /></x-slot:icon>
                    Mark All Read
                </x-ui.button>
            </form>
        </div>

        @if (session('status'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('status') }}</x-ui.alert>
        @endif

        {{-- Unified Filter Toolbar --}}
        <x-ui.panel>
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <nav aria-label="Notification status filter" class="inline-flex items-center gap-1 rounded-[var(--ui-radius-md)] bg-[var(--ui-surface-subtle)] p-1">
                        @foreach ($statusTabs as $tab)
                            @php $isActive = $filters['status'] === $tab['key']; @endphp
                            <a
                                href="{{ $tab['href'] }}"
                                @if ($isActive) aria-current="page" @endif
                                @class([
                                    'inline-flex items-center gap-1.5 rounded-[var(--ui-radius-sm)] px-3 py-1.5 text-xs font-semibold transition-colors',
                                    'bg-[var(--ui-surface)] text-[var(--ui-ink-strong)] shadow-sm' => $isActive,
                                    'text-[var(--ui-ink-muted)] hover:text-[var(--ui-ink-strong)]' => ! $isActive,
                                ])
                            >
                                <span>{{ $tab['label'] }}</span>
                                <span @class([
                                    'rounded-full px-1.5 py-0.5 text-[11px] font-semibold tabular-nums',
                                    'bg-[var(--ui-cobalt-soft)] text-[var(--ui-cobalt-700)]' => $isActive && $tab['key'] === 'unread' && $tab['count'] > 0,
                                    'bg-[var(--ui-surface-subtle)] text-[var(--ui-ink-muted)]' => ! ($isActive && $tab['key'] === 'unread' && $tab['count'] > 0),
                                ])>{{ number_format($tab['count']) }}</span>
                            </a>
                        @endforeach
                    </nav>

                    <p class="text-xs font-medium text-[var(--ui-ink-subtle)]">
                        @if ($pages && $pages->hasPages())
                            Showing {{ $pages->firstItem() }}–{{ $pages->lastItem() }} of {{ number_format($pages->total()) }} matching {{ \Illuminate\Support\Str::plural('notification', $pages->total()) }}
                        @else
                            Showing {{ number_format($notifications->count()) }} of {{ number_format($totalCount) }} {{ \Illuminate\Support\Str::plural('notification', $totalCount) }}
                        @endif
                    </p>
                </div>

                <x-ui.filter-toolbar
                    :action="route('notifications.index')"
                    :reset-url="route('notifications.index')"
                    submit-label="Apply"
                    aria-label="Filter notifications"
                >
                    @if ($filters['status'] === 'unread')
                        <input type="hidden" name="unread" value="1">
                    @elseif ($filters['status'] === 'read')
                        <input type="hidden" name="status" value="read">
                    @endif

                    <x-ui.filter-search
                        id="notif-filter-search"
                        label="Search"
                        :value="$filters['search']"
                        icon="search"
                        :class="$filters['search'] !== '' ? 'ui-filter-control-active' : null"
                        placeholder="Title, message, or dealer"
                    />

                    <x-ui.filter-select
                        id="notif-filter-category"
                        name="category"
                        label="Category"
                        all-label="All categories"
                        :options="$categoryOptions"
                        :value="$filters['category']"
                        :highlighted="$filters['category'] !== ''"
                        icon="filter"
                    />

                    <x-ui.date-range-filter
                        id="notif-filter-received"
                        name="received"
                        label="Date Received"
                        :options="$receivedOptions"
                        :value="$filters['received']"
                        :from="$filters['received_from']"
                        :to="$filters['received_to']"
                        dialog-id="notif-received-range"
                        dialog-title="Date Received"
                        class="flex-[1_1_9.5rem] lg:flex-[1_1_0%]"
                    />
                </x-ui.filter-toolbar>
            </div>
        </x-ui.panel>

        {{-- Clean, Grouped Notification Feed --}}
        <x-ui.panel class="overflow-hidden !p-0">
            @if ($notifications->isEmpty())
                @php
                    $emptyTitle = $hasActiveFilter
                        ? 'No notifications match your filters.'
                        : ($workflowNotificationsEnabled ? 'You are all caught up.' : 'No notifications yet.');
                    $emptyDescription = $hasActiveFilter
                        ? 'Try clearing your search or selecting another status or category.'
                        : ($workflowNotificationsEnabled
                            ? 'New compliance updates and document requests will appear here.'
                            : 'Automated compliance alerts will appear here once workflow notification rules are activated.');
                @endphp
                <x-ui.empty-state
                    icon="bell"
                    :title="$emptyTitle"
                    :description="$emptyDescription"
                >
                    @if ($hasActiveFilter)
                        <x-slot:actions>
                            <x-ui.button :href="route('notifications.index')" variant="secondary" size="sm">
                                Reset Filters
                            </x-ui.button>
                        </x-slot:actions>
                    @endif
                </x-ui.empty-state>
            @else
                <div class="divide-y divide-[var(--ui-divider)]">
                    @foreach ($groupedNotifications as $groupLabel => $groupItems)
                        <section aria-label="{{ $groupLabel }}">
                            <div class="border-b border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)]/70 px-5 py-2">
                                <h2 class="text-[11px] font-bold uppercase tracking-wider text-[var(--ui-ink-muted)]">{{ $groupLabel }}</h2>
                            </div>

                            <ul class="divide-y divide-[var(--ui-divider)]">
                                @foreach ($groupItems as $item)
                                    @php
                                        $dotColor = match ($item['severity']) {
                                            'danger' => 'bg-[var(--ui-crimson-500,#dc2626)]',
                                            'warning' => 'bg-[var(--ui-amber-500,#d97706)]',
                                            default => 'bg-[var(--ui-cobalt-600,#2563eb)]',
                                        };
                                    @endphp
                                    <li @class([
                                        'group flex items-start justify-between gap-4 px-5 py-3.5 transition-colors',
                                        'border-l-[3px] border-l-[var(--ui-cobalt-600,#2563eb)] bg-[var(--ui-cobalt-soft)]/35 hover:bg-[var(--ui-cobalt-soft)]/55' => $item['is_unread'],
                                        'hover:bg-[var(--ui-surface-subtle)]/50' => ! $item['is_unread'],
                                    ])>
                                        <div class="flex min-w-0 flex-1 items-start gap-3">
                                            <span class="mt-2 h-2 w-2 shrink-0 rounded-full {{ $item['is_unread'] ? $dotColor : 'bg-transparent' }}" aria-hidden="true"></span>

                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                                                    <span @class([
                                                        'text-sm leading-snug',
                                                        'font-semibold text-[var(--ui-ink-strong)]' => $item['is_unread'],
                                                        'font-medium text-[var(--ui-ink)]' => ! $item['is_unread'],
                                                    ])>{{ $item['title'] }}</span>
                                                    <time datetime="{{ $item['created_at_iso'] }}" title="{{ $item['created_at_human'] }}" class="shrink-0 text-xs tabular-nums text-[var(--ui-ink-subtle)]">
                                                        {{ $item['created_at_relative'] }}
                                                    </time>
                                                </div>

                                                @if (filled($item['message']))
                                                    <p class="mt-0.5 text-xs leading-relaxed text-[var(--ui-ink-muted)]">{{ $item['message'] }}</p>
                                                @endif

                                                <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-[var(--ui-ink-subtle)]">
                                                    <span class="rounded bg-[var(--ui-surface-subtle)] px-1.5 py-0.5 font-medium text-[var(--ui-ink-muted)]">{{ $item['category'] }}</span>
                                                    @if (filled($item['dealer_name']))
                                                        <span aria-hidden="true">·</span>
                                                        <span class="font-medium text-[var(--ui-ink-muted)]">{{ $item['dealer_name'] }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex shrink-0 items-center self-center">
                                            <form method="POST" action="{{ route('notifications.item-read', $item['id']) }}">
                                                @csrf
                                                <x-ui.button type="submit" :variant="$item['is_unread'] ? 'primary' : 'secondary'" size="sm">
                                                    Open
                                                </x-ui.button>
                                            </form>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            @endif
        </x-ui.panel>

        @if ($pages?->hasPages())
            {{ $pages->links() }}
        @endif
    </div>
</x-app-layout>
