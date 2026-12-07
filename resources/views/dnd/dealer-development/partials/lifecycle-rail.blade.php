<aside class="pl-lifecycle-rail" aria-labelledby="dealer-lifecycle-title">
    <div class="pl-lifecycle-head">
        <h2 class="pl-lifecycle-title" id="dealer-lifecycle-title">Dealer Development lifecycle</h2>
        <div class="pl-lifecycle-sub">
            <span><span x-text="completedCount">{{ $lifecycleCompletedCount }}</span> of {{ count($lifecycleSteps) }} sections complete</span>
            <strong x-text="completionPercent + '%'">{{ $lifecyclePercent }}%</strong>
        </div>
        <div class="pl-lifecycle-bar" role="progressbar" aria-label="Dealer Development lifecycle completion"
            aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $lifecyclePercent }}" :aria-valuenow="completionPercent">
            <div class="pl-lifecycle-bar-fill" :class="{ 'is-complete': completionPercent === 100 }"
                style="width: {{ $lifecyclePercent }}%" :style="{ width: completionPercent + '%' }"></div>
        </div>
    </div>
    <ul class="pl-lifecycle-list">
        @foreach ($lifecycleSteps as $step)
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $step['id'] }}"
                x-data="{ get status() { return this.getStepStatus('{{ $step['id'] }}') } }">
                <span class="pl-lifecycle-node" :class="'is-' + status" aria-hidden="true">
                    <x-icons.check x-show="status === 'completed'" x-cloak width="15" height="15" />
                    <x-icons.clock x-show="status === 'incomplete'" x-cloak width="15" height="15" />
                </span>
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeStepId === '{{ $step['id'] }}' }">
                    <a class="pl-lifecycle-card-trigger pl-lifecycle-step-title" href="#{{ $step['anchor'] }}"
                        :aria-current="activeStepId === '{{ $step['id'] }}' ? 'step' : null"
                        @click.prevent="navigateToStep('{{ $step['id'] }}')">{{ $step['label'] }}</a>
                    <span class="text-xs text-[var(--ui-ink-muted)]"
                        x-text="({ completed: 'Completed', incomplete: 'Pending', active: 'Pending', pending: 'Not Started' })[status]"></span>
                    @if ($step['id'] === 'corporate-documents')
                        @include('dnd.dealer-development.partials.corporate-file-rows')
                    @else
                        <details x-show="status === 'incomplete'" x-cloak>
                            <summary class="cursor-pointer text-xs">Section checklist</summary>
                            <ul class="mt-1 grid gap-1">
                                <template x-for="item in getStepChecklist('{{ $step['id'] }}')" :key="item.label">
                                    <li><button type="button" class="pl-checklist-label text-left"
                                        @click="focusChecklistTarget('{{ $step['id'] }}', item)">
                                        <span x-text="item.completed ? '✓' : '○'" :aria-label="item.completed ? 'Completed' : 'Pending'"></span>
                                        <span x-text="item.label"></span>
                                    </button></li>
                                </template>
                            </ul>
                        </details>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    <div class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-[var(--ui-divider)] pt-4"
        x-show="isCompletedEntry" x-cloak>
        <x-ui.button type="button" size="sm" variant="secondary"
            x-bind:disabled="isSubmitting"
            @click="if (completedUrl) window.location.href = completedUrl">Cancel</x-ui.button>
        <x-ui.button type="button" size="sm"
            x-bind:disabled="isSubmitting"
            @click="saveCompletedEntryChanges()">
            <span x-text="isSubmitting ? 'Saving…' : 'Save Changes'">Save Changes</span>
        </x-ui.button>
    </div>
</aside>
