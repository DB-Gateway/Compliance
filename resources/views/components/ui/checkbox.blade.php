@props([
    'id' => null,
    'name' => null,
    'value' => '1',
    'label' => null,
    'hint' => null,
    'error' => null,
    'checked' => false,
    'disabled' => false,
    'required' => false,
    'inline' => false,
])

@php
    $inputId = $id ?: ($name ? 'ui-checkbox-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim($name, '[]')) : 'ui-checkbox-'.\Illuminate\Support\Str::random(6));
    $hintId = $hint ? $inputId.'-hint' : null;
    $errorId = $error ? $inputId.'-error' : null;
    $describedBy = trim(implode(' ', array_filter([$attributes->get('aria-describedby'), $hintId, $errorId])));
@endphp

<div class="ui-checkbox-field{{ $inline ? ' ui-checkbox-inline' : '' }}{{ $disabled ? ' is-disabled' : '' }}">
    <label for="{{ $inputId }}" class="ui-checkbox-label">
        <input
            type="checkbox"
            id="{{ $inputId }}"
            @if ($name) name="{{ $name }}" @endif
            value="{{ $value }}"
            @checked($checked)
            @disabled($disabled)
            @required($required)
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except(['aria-describedby'])->merge(['class' => 'ui-checkbox']) }}
        />
        <span class="ui-checkbox-text">
            @if (trim((string) $slot) !== '')
                {{ $slot }}
            @elseif ($label !== null)
                {{ $label }}
            @endif
            @if ($required)
                <span class="ui-field-required" aria-hidden="true">*</span>
            @endif
        </span>
    </label>

    @if ($hint)
        <p id="{{ $hintId }}" class="ui-field-hint ui-checkbox-message">{{ $hint }}</p>
    @endif

    @if ($error)
        <x-ui.field-error :id="$errorId" class="ui-checkbox-message" :message="$error" />
    @endif
</div>
