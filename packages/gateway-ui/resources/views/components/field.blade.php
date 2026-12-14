@props([
    'label' => null,
    'for' => null,
    'name' => null,
    'required' => false,
    'hint' => null,
    'error' => null,
    'full' => false,
    'errorBag' => 'default',
    'variant' => 'default',
    'filled' => false,
])

@php
    $fieldKey = $name ?? $for;
    $labelFor = $for ?? $name;
    $resolvedError = $error;

    if ($resolvedError === null && $fieldKey && isset($errors)) {
        $bag = $errorBag === 'default' ? $errors : $errors->getBag($errorBag);
        $resolvedError = $bag?->first($fieldKey);
    }

    $hintId = $labelFor ? $labelFor.'-hint' : null;
    $errorId = $labelFor ? $labelFor.'-error' : null;
    $isFilled = $filled || $variant === 'filled';
    $fieldClasses = trim(implode(' ', array_filter([
        'gateway-ui-field',
        $full ? 'gateway-ui-field-full' : null,
        $isFilled ? 'gateway-ui-field-filled' : null,
    ])));
@endphp

<div {{ $attributes->merge(['class' => $fieldClasses]) }}>
    @if ($label)
        <label @if ($labelFor) for="{{ $labelFor }}" @endif class="gateway-ui-field-label">
            <span>{{ $label }}</span>
            @if ($required)
                <span class="gateway-ui-field-required" aria-hidden="true">*</span>
                <span class="gateway-ui-sr-only">(Required)</span>
            @endif
        </label>
    @endif

    {{ $slot }}

    @if ($hint)
        <p @if ($hintId) id="{{ $hintId }}" @endif class="gateway-ui-field-hint">{{ $hint }}</p>
    @endif

    @if ($resolvedError)
        <p @if ($errorId) id="{{ $errorId }}" @endif class="gateway-ui-field-error" role="alert">{{ $resolvedError }}</p>
    @endif
</div>
