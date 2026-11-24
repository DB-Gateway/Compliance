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
        'ui-field',
        $full ? 'ui-field-full' : null,
        $isFilled ? 'ui-field-filled' : null,
    ])));
@endphp

<div {{ $attributes->merge(['class' => $fieldClasses]) }}>
    @if ($label)
        <label @if ($labelFor) for="{{ $labelFor }}" @endif class="ui-field-label">
            <span>{{ $label }}</span>
            @if ($required)
                <span class="ui-field-required" aria-hidden="true">*</span>
                <span class="sr-only">(Required)</span>
            @endif
        </label>
    @endif

    {{ $slot }}

    @if ($hint)
        <p @if ($hintId) id="{{ $hintId }}" @endif class="ui-field-hint">{{ $hint }}</p>
    @endif

    @if ($resolvedError)
        <p @if ($errorId) id="{{ $errorId }}" @endif class="ui-field-error" role="alert">{{ $resolvedError }}</p>
    @endif
</div>
