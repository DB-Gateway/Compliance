@props([
    'id' => null,
    'title' => '',
    'reference' => '',
    'dismissLabel' => 'Dismiss notification',
    'borderColor' => null,
    'variant' => 'success',
    'duration' => 5000,
    'dismissible' => true,
    'messages' => [],
])

@php
    $urgent = in_array($variant, ['error', 'warning'], true);
    $borderColor ??= match ($variant) {
        'error' => 'var(--ui-crimson-500)',
        'warning' => 'var(--ui-status-current-accent)',
        'info' => 'var(--ui-cobalt-700)',
        default => 'var(--ui-success, #16a34a)',
    };
@endphp

<div
    @if ($id) id="{{ $id }}" @endif
    {{ $attributes->merge(['class' => 'gw-notification-toast']) }}
    data-ui-toast
    data-toast-variant="{{ $variant }}"
    role="{{ $urgent ? 'alert' : 'status' }}"
    aria-live="{{ $urgent ? 'assertive' : 'polite' }}"
    aria-atomic="true"
    x-data="notificationToast({{ (int) $duration }})"
    x-bind:hidden="!visible"
    x-on:mouseenter="pauseClose()"
    x-on:mouseleave="scheduleClose()"
    x-on:focusin="pauseClose()"
    x-on:focusout="scheduleClose()"
    style="border-left-color: {{ $borderColor }};"
>
    <div style="display: flex; align-items: start; gap: 12px;">
        <div class="min-w-0 break-words" data-toast-content>
            @if (filled($title) || filled($reference))
                <strong>{{ $title }}@if (filled($title) && filled($reference)) · @endif{{ $reference }}</strong>
            @endif
            @if ($messages)
                <ul class="mt-1 list-disc pl-4">
                    @foreach ($messages as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @elseif (trim((string) $slot) !== '')
                <div class="mt-1">{{ $slot }}</div>
            @endif
        </div>
        @if ($dismissible)
            <button
                type="button"
                x-on:click="close()"
                aria-label="{{ $dismissLabel }}"
                style="margin-left: auto; border: 0; background: transparent; color: inherit; cursor: pointer; font-size: 20px; line-height: 1;"
            >&times;</button>
        @endif
    </div>
</div>
