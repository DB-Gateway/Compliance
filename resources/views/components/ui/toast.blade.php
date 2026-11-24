@props([
    'id' => null,
    'title' => '',
    'reference' => '',
    'dismissLabel' => 'Dismiss notification',
    'borderColor' => 'var(--ui-success, #16a34a)',
    'duration' => 5000,
])

<div
    @if ($id) id="{{ $id }}" @endif
    {{ $attributes->merge(['class' => 'gw-notification-toast']) }}
    role="status"
    aria-live="polite"
    aria-atomic="true"
    x-data="{
        visible: true,
        timer: null,
        scheduleClose() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => { this.visible = false; }, {{ (int) $duration }});
        },
        pauseClose() {
            clearTimeout(this.timer);
        },
        close() {
            clearTimeout(this.timer);
            this.visible = false;
        }
    }"
    x-init="scheduleClose()"
    x-show="visible"
    x-on:mouseenter="pauseClose()"
    x-on:mouseleave="scheduleClose()"
    x-on:focusin="pauseClose()"
    x-on:focusout="scheduleClose()"
    style="border-left-color: {{ $borderColor }};"
>
    <div style="display: flex; align-items: start; gap: 12px;">
        <div>
            @if (filled($title) || filled($reference))
                <strong>{{ $title }}@if (filled($title) && filled($reference)) · @endif{{ $reference }}</strong>
            @endif
            @if (trim((string) $slot) !== '')
                <p style="margin: 4px 0 0;">{{ $slot }}</p>
            @endif
        </div>
        <button
            type="button"
            x-on:click="close()"
            aria-label="{{ $dismissLabel }}"
            style="border: 0; background: transparent; color: inherit; cursor: pointer; font-size: 20px; line-height: 1;"
        >&times;</button>
    </div>
</div>
