@props(['tone', 'title', 'message', 'dismiss'])

<div {{ $attributes->class('dd-toast-card') }}
    x-bind:class="{ 'is-info': {{ $tone }} === 'info', 'is-warning': {{ $tone }} === 'warning' }">
    <span class="dd-toast-icon" aria-hidden="true">
        <x-icons.circle-check width="19" height="19" x-show="{{ $tone }} === 'success'" />
        <x-icons.bell width="19" height="19" x-show="{{ $tone }} === 'info'" />
        <x-icons.triangle-alert width="19" height="19" x-show="{{ $tone }} === 'warning'" />
    </span>
    <div class="dd-toast-content">
        <strong x-text="{{ $title }}"></strong>
        <p x-show="{{ $message }}" x-text="{{ $message }}"></p>
    </div>
    <button type="button" class="dd-toast-dismiss" x-bind:aria-label="'Dismiss ' + {{ $title }}" x-on:click="{{ $dismiss }}">
        <x-icons.x width="17" height="17" aria-hidden="true" />
    </button>
</div>
