@props([
    'id' => 'gw-unread-notifications-modal',
    'title' => 'Unread Notifications',
    'eyebrow' => 'NEW UPDATES',
    'description' => 'Review new unread notifications assigned to your account.',
    'size' => 'md',
    'variant' => 'info',
    'viewAllUrl' => null,
    'notifications' => [],
    'unreadCount' => null,
])

@php
    $items = collect($notifications);
    $resolvedCount = $unreadCount ?? $items->count();
    $resolvedViewAllUrl = $viewAllUrl ?? route('requests.notifications');
@endphp

<x-ui.dialog
    :id="$id"
    :eyebrow="$eyebrow"
    :title="$title"
    :description="$description"
    :size="$size"
    :variant="$variant"
    data-notification-modal="true"
    {{ $attributes }}
>
    <x-slot:icon>
        <x-icons.bell width="20" height="20" />
    </x-slot:icon>

    <div class="ui-notification-modal-summary">
        <x-ui.badge variant="brand" :dot="true" size="sm" :id="$id.'-count'">
            <span data-notification-modal-count-text>{{ $resolvedCount }} unread</span>
        </x-ui.badge>
        <span class="ui-notification-modal-hint">Click a notification to mark it as read and open it.</span>
    </div>

    <div class="ui-notification-modal-list" id="{{ $id }}-list" aria-live="polite">
        @forelse ($items as $entry)
            <a
                class="ui-notification-modal-item"
                href="{{ $entry['url'] ?? '#' }}"
                @if (! empty($entry['read_url']))
                    data-notification-read-url="{{ $entry['read_url'] }}"
                    data-notification-unread="1"
                @endif
            >
                <span class="ui-notification-modal-item-icon" aria-hidden="true">
                    <x-icons.bell width="16" height="16" />
                </span>
                <div class="ui-notification-modal-item-body">
                    <div class="ui-notification-modal-item-top">
                        <strong>{{ $entry['title'] ?? 'Notification' }}</strong>
                        @if (! empty($entry['time']))
                            <small>{{ $entry['time'] }}</small>
                        @endif
                    </div>
                    <span>{{ $entry['subject'] ?? $entry['request_number'] ?? '' }}</span>
                </div>
            </a>
        @empty
            <p class="ui-notification-modal-empty">No unread notifications.</p>
        @endforelse
    </div>

    {{ $slot }}

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
        <x-ui.button type="button" variant="secondary" :id="$id.'-read-all'" :disabled="$resolvedCount < 1">
            Mark all read
        </x-ui.button>
        <x-ui.button :href="$resolvedViewAllUrl" variant="navy">View all notifications</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
