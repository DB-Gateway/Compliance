@props(['id' => 'gateway-ui-toast-stack'])

<div
    id="{{ $id }}"
    {{ $attributes->class(['gateway-ui-toast-stack']) }}
    data-gateway-ui-toast-stack
    role="status"
    aria-live="polite"
    aria-atomic="false"
    aria-relevant="additions text"
>
    {{ $slot }}
    <template data-gateway-ui-toast-template><x-gateway-ui::toast /></template>
</div>
