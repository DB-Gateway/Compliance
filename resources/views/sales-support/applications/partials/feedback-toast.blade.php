<template x-for="feedback in {{ $toastSource }} ? [{{ $toastSource }}] : []" :key="feedback.id">
    <div class="contents">
        <template x-if="feedback.variant === 'loading'">
            <x-ui.toast variant="info" :duration="0" :dismissible="false">
                <div class="grid min-w-[220px] gap-1.5">
                    <div class="flex items-center justify-between gap-3 text-xs font-medium">
                        <span x-text="feedback.message"></span>
                        <span class="shrink-0 tabular-nums text-[var(--ui-cobalt-700)]" x-text="(feedback.progress ?? 0) + '%'"></span>
                    </div>
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-[var(--ui-surface-subtle)]" role="progressbar"
                        :aria-valuenow="feedback.progress ?? 0" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-full rounded-full bg-[var(--ui-cobalt-700)] transition-[width] duration-200 ease-out"
                            :style="{ width: (feedback.progress ?? 0) + '%' }"></div>
                    </div>
                </div>
            </x-ui.toast>
        </template>
        @foreach (['success', 'warning', 'error'] as $variant)
            <template x-if="feedback.variant === '{{ $variant }}'">
                <x-ui.toast :variant="$variant" :duration="$variant === 'error' ? 0 : 5000">
                    <span x-text="feedback.message"></span>
                </x-ui.toast>
            </template>
        @endforeach
    </div>
</template>
