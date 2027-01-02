@props([
    'id' => null,
    'title' => '',
    'reference' => '',
    'dismissLabel' => 'Dismiss notification',
    'variant' => 'success',
    'duration' => 5000,
    'dismissible' => true,
    'messages' => [],
])

@php
    $normalized = strtolower(trim((string) $variant));
    $resolvedVariant = match ($normalized) {
        'danger' => 'error',
        'error', 'warning', 'info' => $normalized,
        default => 'success',
    };
    $urgent = in_array($resolvedVariant, ['error', 'warning'], true);
    $toneClass = match ($resolvedVariant) {
        'info' => 'is-info',
        'warning' => 'is-warning',
        'error' => 'is-error',
        default => '',
    };
    $defaultTitle = match ($resolvedVariant) {
        'error' => 'Action could not be completed',
        'warning' => 'Action required',
        'info' => 'Update',
        default => 'Changes saved',
    };
    $resolvedTitle = filled($title) ? $title : $defaultTitle;
    $resolvedReference = filled($reference) ? ' · '.$reference : '';
@endphp

<div
    @if ($id) id="{{ $id }}" @endif
    {{ $attributes->merge(['class' => trim('ui-toast-card dd-toast-card '.$toneClass)]) }}
    data-ui-toast
    data-toast-variant="{{ $resolvedVariant }}"
    role="{{ $urgent ? 'alert' : 'status' }}"
    aria-live="{{ $urgent ? 'assertive' : 'polite' }}"
    aria-atomic="true"
    x-data="notificationToast({{ (int) $duration }})"
    x-bind:hidden="!visible"
    x-on:mouseenter="pauseClose()"
    x-on:mouseleave="scheduleClose()"
    x-on:focusin="pauseClose()"
    x-on:focusout="scheduleClose()"
>
    <span class="ui-toast-icon dd-toast-icon" aria-hidden="true">
        @if ($resolvedVariant === 'success')
            <x-icons.circle-check width="19" height="19" />
        @elseif ($resolvedVariant === 'info')
            <x-icons.bell width="19" height="19" />
        @else
            <x-icons.triangle-alert width="19" height="19" />
        @endif
    </span>

    <div class="ui-toast-content dd-toast-content" data-toast-content>
        <strong>{{ $resolvedTitle }}{{ $resolvedReference }}</strong>
        @if ($messages)
            <ul class="mt-1 list-disc pl-4">
                @foreach ($messages as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @elseif (trim((string) $slot) !== '')
            <p>{{ $slot }}</p>
        @endif
    </div>

    @if ($dismissible)
        <button
            type="button"
            class="ui-toast-dismiss dd-toast-dismiss"
            x-on:click="close()"
            aria-label="{{ $dismissLabel }}"
        >
            <x-icons.x width="17" height="17" aria-hidden="true" />
        </button>
    @endif
</div>
