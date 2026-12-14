@props([
    'type' => 'text',
    'name' => null,
    'id' => null,
    'invalid' => null,
    'errorBag' => 'default',
    'variant' => 'default',
    'filled' => false,
])

@php
    $resolvedId = $id ?? $name;
    $errorKey = $name ? preg_replace('/\[(.*?)\]/', '.$1', $name) : null;
    $errorKey = $errorKey ? rtrim($errorKey, '.') : null;
    $isInvalid = $invalid;

    if ($isInvalid === null && $errorKey && isset($errors)) {
        $bag = $errorBag === 'default' ? $errors : $errors->getBag($errorBag);
        $isInvalid = $bag?->has($errorKey) ?? false;
    }

    $isFilled = $filled || $variant === 'filled';
    $isSurface = $variant === 'surface';
    $classes = trim(implode(' ', array_filter([
        'gateway-ui-input',
        $isFilled ? 'gateway-ui-input-filled' : null,
        $isSurface ? 'gateway-ui-input-surface' : null,
    ])));
@endphp

<input
    type="{{ $type }}"
    @if ($resolvedId) id="{{ $resolvedId }}" @endif
    @if ($name) name="{{ $name }}" @endif
    @if ($isInvalid) aria-invalid="true" @endif
    {{ $attributes->merge(['class' => $classes]) }}
>
