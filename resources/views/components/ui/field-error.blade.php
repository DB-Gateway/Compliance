@props([
    'id' => null,
    'message' => null,
    'role' => 'alert',
    'icon' => false,
])

<p
    @if ($id) id="{{ $id }}" @endif
    @if ($role) role="{{ $role }}" @endif
    {{ $attributes->merge(['class' => 'ui-field-error' . ($icon ? ' ui-field-error-with-icon' : '')]) }}
>
    @if ($icon)
        <x-icons.triangle-alert width="13" height="13" class="ui-field-error-icon" aria-hidden="true" />
    @endif
    @if ($message !== null)
        {{ $message }}
    @else
        {{ $slot }}
    @endif
</p>
