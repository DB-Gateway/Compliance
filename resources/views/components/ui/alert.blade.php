@props([
    'variant' => 'info',
    'title' => null,
    'messages' => [],
    'dismissible' => false,
])

@php
    $normalized = strtolower(trim((string) $variant));
    $variantClass = match ($normalized) {
        'success' => 'ui-alert-success',
        'warning' => 'ui-alert-warning',
        'error', 'danger' => 'ui-alert-error',
        default => 'ui-alert-info',
    };

    $role = in_array($normalized, ['error', 'danger', 'warning'], true) ? 'alert' : 'status';
    $messageList = is_iterable($messages) ? collect($messages)->filter()->values()->all() : (array) $messages;
@endphp

<div role="{{ $role }}" {{ $attributes->merge(['class' => 'ui-alert '.$variantClass]) }}>
    <div class="ui-alert-content">
        @if ($title)
            <strong class="ui-alert-title">{{ $title }}</strong>
        @endif

        @if (! empty($messageList))
            <ul class="ui-alert-list">
                @foreach ($messageList as $msg)
                    <li>{{ $msg }}</li>
                @endforeach
            </ul>
        @else
            {{ $slot }}
        @endif
    </div>

    @if ($dismissible)
        <button type="button" class="ui-dialog-close" onclick="this.closest('.ui-alert')?.remove()" aria-label="Dismiss message">&times;</button>
    @endif
</div>
