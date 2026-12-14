@props(['title' => '', 'message' => null, 'variant' => 'success', 'duration' => 4500])

<article
    {{ $attributes->class(['gateway-ui-toast-card', 'is-info' => $variant === 'info', 'is-warning' => $variant === 'warning']) }}
    data-gateway-ui-toast-card
    data-toast-duration="{{ (int) $duration }}"
>
    <div class="gateway-ui-toast-content">
        <strong data-toast-card-title>{{ $title }}</strong>
        <span data-toast-card-message>{{ $message ?? $slot }}</span>
    </div>
    <button type="button" class="gateway-ui-toast-dismiss" data-toast-dismiss aria-label="Dismiss notification">
        <x-gateway-ui::icon name="x" width="14" height="14" />
    </button>
</article>
