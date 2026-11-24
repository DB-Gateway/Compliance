@props([
    'variant' => 'default',
    'filled' => false,
])

@php
    $isFilled = $filled || $variant === 'filled';
    $classes = trim('ui-readonly'.($isFilled ? ' ui-readonly-filled' : ''));
@endphp

<div {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</div>
