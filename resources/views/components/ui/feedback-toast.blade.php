@props([
    'source' => 'pageToast',
    'dismiss' => null,
])

@php
    $dismissAction = $dismiss ?? "{$source} = null";
@endphp

<div class="ui-toast-stack dd-toast-stack">
    <template x-for="feedback in ({{ $source }} && {{ $source }}.visible !== false) ? [{{ $source }}] : []" :key="feedback.id || (feedback.title + '|' + feedback.message)">
        @php($toneExpr = '(feedback.variant || feedback.tone || "info")')
        <div
            class="ui-toast-card dd-toast-card"
            :class="{
                'is-info': {{ $toneExpr }} === 'info' || {{ $toneExpr }} === 'loading',
                'is-warning': {{ $toneExpr }} === 'warning',
                'is-error': {{ $toneExpr }} === 'error'
            }"
            :role="({{ $toneExpr }} === 'error' || {{ $toneExpr }} === 'warning') ? 'alert' : 'status'"
            :aria-live="({{ $toneExpr }} === 'error' || {{ $toneExpr }} === 'warning') ? 'assertive' : 'polite'"
            aria-atomic="true"
            @unless ($dismiss)
                x-data="{
                    timer: null,
                    startTimer() {
                        clearTimeout(this.timer);
                        const tone = feedback.variant || feedback.tone || 'info';
                        if (tone === 'loading' || tone === 'error') return;
                        this.timer = setTimeout(() => { {{ $dismissAction }}; }, tone === 'warning' ? 10000 : 7000);
                    },
                    pauseTimer() { clearTimeout(this.timer); }
                }"
                x-init="startTimer()"
                @mouseenter="pauseTimer()"
                @mouseleave="startTimer()"
                @focusin="pauseTimer()"
                @focusout="startTimer()"
            @endunless
        >
            <span class="ui-toast-icon dd-toast-icon" aria-hidden="true">
                <x-icons.circle-check width="19" height="19" x-show="{{ $toneExpr }} === 'success'" x-cloak />
                <x-icons.upload width="19" height="19" x-show="{{ $toneExpr }} === 'loading'" x-cloak />
                <x-icons.bell width="19" height="19" x-show="{{ $toneExpr }} === 'info'" x-cloak />
                <x-icons.triangle-alert width="19" height="19" x-show="{{ $toneExpr }} === 'warning' || {{ $toneExpr }} === 'error'" x-cloak />
            </span>

            <div class="ui-toast-content dd-toast-content">
                <strong x-text="feedback.title || ({
                    loading: 'Uploading…',
                    success: 'Changes saved',
                    warning: 'Action required',
                    error: 'Action could not be completed',
                    info: 'Update'
                })[{{ $toneExpr }}] || 'Update'"></strong>

                <p x-show="feedback.message" x-text="feedback.message"></p>

                <template x-if="{{ $toneExpr }} === 'loading'">
                    <div class="ui-toast-progress">
                        <div class="ui-toast-progress-meta">
                            <span>Progress</span>
                            <span class="tabular-nums" x-text="(feedback.progress ?? 0) + '%'"></span>
                        </div>
                        <div class="ui-toast-progress-track" role="progressbar"
                            :aria-valuenow="feedback.progress ?? 0" aria-valuemin="0" aria-valuemax="100">
                            <div class="ui-toast-progress-bar" :style="{ width: (feedback.progress ?? 0) + '%' }"></div>
                        </div>
                    </div>
                </template>
            </div>

            <button
                type="button"
                class="ui-toast-dismiss dd-toast-dismiss"
                x-show="{{ $toneExpr }} !== 'loading'"
                x-bind:aria-label="'Dismiss ' + (feedback.title || feedback.message || 'notification')"
                @click="{{ $dismissAction }}"
            >
                <x-icons.x width="17" height="17" aria-hidden="true" />
            </button>
        </div>
    </template>
</div>
