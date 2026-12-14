@props([
    'name' => null,
    'id' => null,
    'invalid' => null,
    'errorBag' => 'default',
    'variant' => 'default',
    'filled' => false,
])

@php
    $resolvedId = $id ?? ($name ? rtrim(str_replace(['[', ']'], '', $name), '_') : null);
    $errorKey = $name ? rtrim(preg_replace('/\[(.*?)\]/', '.$1', $name), '.') : null;
    $isInvalid = $invalid;

    if ($isInvalid === null && $errorKey && isset($errors)) {
        $bag = $errorBag === 'default' ? $errors : $errors->getBag($errorBag);
        $isInvalid = ($bag?->has($errorKey) ?? false) || ($bag?->has($errorKey.'.*') ?? false);
    }

    $isFilled = $filled || $variant === 'filled';
    $classes = trim('gateway-ui-file-input'.($isFilled ? ' gateway-ui-file-input-filled' : ''));
@endphp

<input
    type="file"
    @if ($resolvedId) id="{{ $resolvedId }}" @endif
    @if ($name) name="{{ $name }}" @endif
    @if ($isInvalid) aria-invalid="true" @endif
    {{ $attributes->merge(['class' => $classes]) }}
>
