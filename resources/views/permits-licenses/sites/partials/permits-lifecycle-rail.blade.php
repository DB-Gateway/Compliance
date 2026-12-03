@php
    $overallDone = count($permitSteps) > 0 && $permitsCompletedCount === count($permitSteps);
    $overallStatus = $overallDone
        ? ['variant' => 'resolved', 'label' => 'COMPLETED']
        : ($permitsCompletedCount > 0 || collect($permitSteps)->contains(fn ($s) => ($s['status'] ?? '') === 'incomplete')
            ? ['variant' => 'info', 'label' => 'IN PROGRESS']
            : ['variant' => 'pending', 'label' => 'PENDING']);
@endphp

<aside id="permits-lifecycle-rail" class="pl-lifecycle-rail" aria-label="Business Permit Requirements Processing Lifecycle">
    <div class="pl-lifecycle-head">
        <div class="pl-lifecycle-pills">
            <span class="pl-lifecycle-tag">PERMITS LIFECYCLE</span>
            <x-ui.badge :variant="$overallStatus['variant']" size="sm">{{ $overallStatus['label'] }}</x-ui.badge>
        </div>

        <h2 class="pl-lifecycle-title">Processing Lifecycle</h2>

        <div class="pl-lifecycle-sub">
            <span>{{ $permitsCompletedCount }} of {{ count($permitSteps) }} steps completed</span>
            <strong class="text-[var(--ui-ink-strong)]">{{ $permitsCompletionPercent }}%</strong>
        </div>

        <div class="pl-lifecycle-bar" role="progressbar" aria-valuenow="{{ $permitsCompletionPercent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Permits completion progress">
            <div class="pl-lifecycle-bar-fill {{ $overallDone ? 'is-complete' : '' }}" style="width: {{ $permitsCompletionPercent }}%"></div>
        </div>
    </div>

    <ol class="pl-lifecycle-list">
        @foreach ($permitSteps as $step)
            @php
                $status = $step['optional'] ? 'optional' : $step['status'];
                $isCompleted = $status === 'completed';
                $isIncomplete = $status === 'incomplete';
                $isOptional = $status === 'optional';
                $badgeVariant = match ($status) {
                    'completed' => 'resolved',
                    'incomplete' => 'in-progress',
                    'optional' => 'neutral',
                    default => 'pending',
                };
                $badgeLabel = match ($status) {
                    'completed' => 'COMPLETED',
                    'incomplete' => 'IN PROGRESS',
                    'optional' => 'OPTIONAL',
                    default => 'PENDING',
                };
                $summaryRows = $step['summary_rows'] ?? [];
            @endphp

            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $step['id'] }}">
                <span
                    class="pl-lifecycle-node {{ $isCompleted ? 'is-completed' : ($isIncomplete ? 'is-incomplete' : ($isOptional ? 'is-optional' : 'is-pending')) }}"
                    :class="activeLifecycleStep === '{{ $step['id'] }}' && '{{ $status }}' !== 'completed' ? 'is-active' : ''"
                    aria-hidden="true"
                >
                    @if ($isOptional)
                        <x-icons.circle-minus width="15" height="15" />
                    @elseif ($isCompleted)
                        <x-icons.check width="15" height="15" />
                    @else
                        <span class="pl-lifecycle-dot"></span>
                    @endif
                </span>

                <div
                    class="pl-lifecycle-card"
                    :class="{ 'is-selected': activeLifecycleStep === '{{ $step['id'] }}' }"
                >
                    <button
                        type="button"
                        class="pl-lifecycle-card-trigger"
                        @click="focusLifecycleStep('{{ $step['id'] }}', '{{ $step['anchor'] }}')"
                    >
                        <span class="pl-lifecycle-step-title">Step {{ $step['step_number'] }}: {{ $step['title'] }}</span>
                        <x-ui.badge :variant="$badgeVariant" size="sm" class="shrink-0">{{ $badgeLabel }}</x-ui.badge>
                    </button>

                    @if (! empty($step['progress_summary']) && ! $isCompleted)
                        <p class="m-0 text-xs text-[var(--ui-ink-muted)]">{{ $step['progress_summary'] }}</p>
                    @endif

                    @if (! empty($summaryRows) && ($isCompleted || $isIncomplete))
                        <div class="pl-lifecycle-kv" x-show="activeLifecycleStep === '{{ $step['id'] }}' || {{ $isCompleted ? 'true' : 'false' }}">
                            @foreach ($summaryRows as $row)
                                <div class="pl-lifecycle-kv-row">
                                    <span class="pl-lifecycle-kv-label">{{ $row['label'] }}</span>
                                    <span class="pl-lifecycle-kv-val {{ match ($row['tone'] ?? 'default') { 'done' => 'is-done', 'warn' => 'is-warn', 'danger' => 'is-danger', 'muted' => 'is-muted', default => '' } }}">
                                        @if ($row['value'] === 'Optional')
                                            <x-icons.circle-minus width="13" height="13" class="inline-block" />
                                        @endif
                                        {{ $row['value'] }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($isCompleted && ! empty($step['completed_at']))
                        <span class="pl-lifecycle-time">
                            <x-icons.clock width="12" height="12" aria-hidden="true" />
                            <span>{{ $step['completed_at'] }}</span>
                        </span>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</aside>
