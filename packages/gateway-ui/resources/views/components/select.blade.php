@props([
    'name' => null,
    'id' => null,
    'invalid' => null,
    'errorBag' => 'default',
    'variant' => 'default',
    'filled' => false,
])

@php
    $resolvedId = $id ?? $name;
    $errorKey = $name ? rtrim(preg_replace('/\[(.*?)\]/', '.$1', $name), '.') : null;
    $isInvalid = $invalid;

    if ($isInvalid === null && $errorKey && isset($errors)) {
        $bag = $errorBag === 'default' ? $errors : $errors->getBag($errorBag);
        $isInvalid = $bag?->has($errorKey) ?? false;
    }

    $isFilled = $filled || $variant === 'filled';
    $isSurface = $variant === 'surface';
    $classes = trim(implode(' ', array_filter([
        'gateway-ui-select',
        $isFilled ? 'gateway-ui-select-filled' : null,
        $isSurface ? 'gateway-ui-select-surface' : null,
    ])));
@endphp

<select
    @if ($resolvedId) id="{{ $resolvedId }}" @endif
    @if ($name) name="{{ $name }}" @endif
    @if ($isInvalid) aria-invalid="true" @endif
    {{ $attributes->merge(['class' => $classes]) }}
>
    {{ $slot }}
</select>
