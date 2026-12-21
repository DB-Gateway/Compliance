<aside class="pl-lifecycle-rail" aria-labelledby="dealer-lifecycle-title">
    <div class="pl-lifecycle-head">
        <h2 class="pl-lifecycle-title" id="dealer-lifecycle-title">Dealer Development</h2>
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
            @php
                $validityExpression = match ($step['id']) {
                    'lease-details' => 'this.describeDateRangeValidity(this.lease.start_date, this.applicableLeaseEndDate, false, 6)',
                    'project-plan-billing' => 'this.describeDateRangeValidity(this.projectPlan.start_date, this.projectPlan.actual_end_date, true)',
                    default => null,
                };
            @endphp
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $step['id'] }}"
                x-data="{
                    get status() { return this.getStepStatus('{{ $step['id'] }}') },
                    @if ($validityExpression) get validity() { return {{ $validityExpression }} }, @endif
                }">
                <span class="pl-lifecycle-node" :class="'is-' + status" aria-hidden="true">
                    <x-icons.check x-show="status === 'completed'" x-cloak width="15" height="15" />
                    <x-icons.clock x-show="status === 'incomplete'" x-cloak width="15" height="15" />
                </span>
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeStepId === '{{ $step['id'] }}' }">
                    <div class="{{ $validityExpression ? 'pl-rail-validity-row' : 'contents' }}">
                        <a class="pl-lifecycle-card-trigger pl-lifecycle-step-title" href="#{{ $step['anchor'] }}"
                            :aria-current="activeStepId === '{{ $step['id'] }}' ? 'step' : null"
                            @click.prevent="navigateToStep('{{ $step['id'] }}')" @if ($step['id'] === 'lease-details') x-text="propertyTenure === 'owned' ? 'Site Details' : 'Lease Documents'" @endif>{{ $step['id'] === 'lease-details' && ($formState['property_tenure'] ?? 'leased') === 'owned' ? 'Site Details' : $step['label'] }}</a>
                        @if ($validityExpression)
                            <span class="pl-rail-validity font-semibold" @if ($step['id'] === 'lease-details') x-show="propertyTenure !== 'owned'" @endif>Validity</span>
                        @endif
                    </div>
                    <div class="{{ $validityExpression ? 'pl-rail-validity-row pl-rail-document' : 'contents' }}"
                        @if ($validityExpression) data-validity-state="undated" :data-validity-state="validity.state" @endif>
                        <span class="text-xs text-[var(--ui-ink-muted)]"
                            x-text="({ completed: 'Completed', incomplete: 'Pending', active: 'Pending', pending: 'Not Started' })[status]"></span>
                        @if ($validityExpression)
                            <time class="pl-rail-validity font-medium tabular-nums" x-cloak x-show="validity.date{{ $step['id'] === 'lease-details' ? " && propertyTenure !== 'owned'" : '' }}"
                                :datetime="validity.date" :title="validity.date">
                                <span class="sr-only" x-show="validity.state === 'expiring'">Expiring soon. </span>
                                <span x-text="validity.label"></span>
                            </time>
                            <span class="pl-rail-validity" x-show="!validity.date{{ $step['id'] === 'lease-details' ? " && propertyTenure !== 'owned'" : '' }}">
                                <span class="sr-only">No validity date</span><span aria-hidden="true">—</span>
                            </span>
                        @endif
                    </div>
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
                </div>
            </li>
        @endforeach
    </ul>
    <div class="dd-rail-actions mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-[var(--ui-divider)] pt-4"
        x-show="isCompletedEntry && !readOnlyDnd" x-cloak>
        <x-ui.button type="button" size="sm" variant="secondary"
            x-bind:disabled="isSubmitting"
            @click="if (completedUrl) window.location.href = completedUrl">Cancel</x-ui.button>
        <x-ui.button type="button" size="sm"
            x-bind:disabled="isSubmitting"
            @click="saveCompletedEntryChanges()">
            <span x-text="isSubmitting ? 'Saving…' : 'Save Changes'">Save Changes</span>
        </x-ui.button>
    </div>
    @if ($isSystemAdministrator)
        <section class="dd-activity-panel" aria-labelledby="dealer-activity-title" x-show="dealerApplicationId" x-cloak>
            <h2 id="dealer-activity-title" class="pl-lifecycle-title">Activity history</h2>
            <p class="ui-field-hint" x-show="!dealerActivity.length">No activity recorded yet.</p>
            <ol aria-label="Latest 30 application events">
                <template x-for="event in dealerActivity" :key="event.id">
                    <li>
                        <strong x-text="event.actor"></strong>
                        <span class="ui-field-hint" x-text="event.time"></span>
                        <p x-text="event.description"></p>
                    </li>
                </template>
            </ol>
        </section>
    @endif
</aside>
