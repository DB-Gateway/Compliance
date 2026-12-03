@props([
    'steps' => [],
    'initialCompletion' => 0,
    'initialCompletedCount' => 0,
    'initialActiveId' => null,
    'ariaLabel' => 'Form section progress',
    'heading' => null,
    'showPercentage' => false,
    'alpineControlled' => true,
    'interactive' => true,
    'showIncompleteChecklist' => false,
    'showOptionalStatus' => false,
])

@php
    $totalSteps = count($steps);
    $statusLabels = ['optional' => 'Not applicable', 'active' => 'In progress', 'pending' => 'Pending', 'completed' => 'Completed', 'incomplete' => 'Needs attention'];
    $resolvedActiveId = $initialActiveId ?? ($steps[0]['id'] ?? null);
    $activeLabel = $steps[0]['label'] ?? '';
    $stepperTag = $interactive ? 'nav' : 'div';
    $stepTag = $interactive ? 'a' : 'span';

    foreach ($steps as $s) {
        if (($s['id'] ?? null) === $resolvedActiveId) {
            $activeLabel = $s['label'] ?? '';
            break;
        }
    }
@endphp

<div
    {{ $attributes->merge(['class' => 'ui-sticky-stepper-wrap']) }}
    @if ($alpineControlled && $interactive)
        x-ref="stickyStepperWrap"
    @endif
>
    <{{ $stepperTag }}
        class="ui-sticky-stepper"
        aria-label="{{ $ariaLabel }}"
        @unless ($interactive)
            role="group"
        @endunless
        @if ($alpineControlled && $interactive)
            x-ref="stickyStepperNav"
            :class="{ 'is-stuck': isStepperStuck }"
        @endif
    >
        <div @class(['ui-sticky-stepper-top', 'ui-sticky-stepper-top-with-action' => isset($action)])>
            <div class="ui-sticky-stepper-summary">
                @if ($heading)
                    <h2 class="ui-panel-title">{{ $heading }}</h2>
                @endif
                <div class="ui-sticky-stepper-meta">
                @if ($interactive)
                    <span @if ($alpineControlled) x-text="activeStepLabel" @endif>{{ $activeLabel }}</span>
                    <span class="ui-sticky-stepper-meta-sep" aria-hidden="true">·</span>
                @endif
                <span>
                    <span @if ($alpineControlled) x-text="completedCount" @endif>{{ $initialCompletedCount }}</span>
                    of {{ $totalSteps }} available sections completed
                </span>
                </div>
            </div>

            <div class="ui-sticky-stepper-progress">
                <div
                    class="ui-sticky-stepper-bar"
                    role="progressbar"
                    aria-label="Overall form completion"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ $initialCompletion }}"
                    @if ($alpineControlled)
                        :aria-valuenow="completionPercent"
                    @endif
                >
                    <div
                        class="ui-sticky-stepper-bar-fill {{ $initialCompletion >= 100 ? 'is-complete' : '' }}"
                        style="width: {{ $initialCompletion }}%;"
                        @if ($alpineControlled)
                            :style="'width: ' + completionPercent + '%'"
                            :class="{ 'is-complete': completionPercent >= 100 }"
                        @endif
                    ></div>
                </div>
                @if ($showPercentage)
                    <span @class(['ui-sticky-stepper-percent', 'is-complete' => $initialCompletion >= 100]) aria-hidden="true"
                        @if ($alpineControlled) :class="{ 'is-complete': completionPercent >= 100 }" x-text="completionPercent + '%'" @endif>{{ $initialCompletion }}%</span>
                @endif
            </div>
            @isset($action)
                <div class="ui-sticky-stepper-action">{{ $action }}</div>
            @endisset
        </div>

        <ol class="ui-sticky-stepper-list">
            @foreach ($steps as $index => $step)
                @php
                    $stepId = $step['id'] ?? 'step-'.$index;
                    $stepLabel = $step['label'] ?? 'Step '.($index + 1);
                    $stepAnchor = $step['anchor'] ?? 'section-'.$stepId;
                    $initialStatus = $step['status'] ?? ($stepId === $resolvedActiveId ? 'active' : 'pending');
                    if ($showOptionalStatus && !empty($step['optional'])) {
                        $initialStatus = 'optional';
                    }
                @endphp
                <li class="ui-sticky-stepper-item">
                    <{{ $stepTag }}
                        class="ui-sticky-stepper-btn is-{{ $initialStatus }}"
                        @if ($interactive)
                            href="#{{ $stepAnchor }}"
                            data-step-trigger="{{ $stepId }}"
                            @if ($stepId === $resolvedActiveId) aria-current="step" @endif
                        @endif
                        @if ($alpineControlled)
                            :class="stepButtonClasses('{{ $stepId }}')"
                            @if ($interactive)
                                @click.prevent="navigateToStep('{{ $stepId }}')"
                                :aria-current="activeStepId === '{{ $stepId }}' ? 'step' : null"
                            @endif
                            @if ($interactive && $showIncompleteChecklist)
                                @mouseenter="showIncompleteChecklist('{{ $stepId }}', $el)"
                                @mouseleave="scheduleHideIncompleteChecklist()"
                                @focus="showIncompleteChecklist('{{ $stepId }}', $el)"
                                @blur="scheduleHideIncompleteChecklist()"
                                @keydown.escape="hideIncompleteChecklist()"
                            @endif
                        @endif
                    >
                        <span class="ui-sticky-stepper-icon" aria-hidden="true">
                            @if ($alpineControlled)
                                @if ($showOptionalStatus)
                                    <span x-show="getStepStatus('{{ $stepId }}') === 'optional'" @if ($initialStatus !== 'optional') x-cloak @endif>
                                        <x-icons.circle-minus width="16" height="16" />
                                    </span>
                                @endif
                                <span x-show="getStepStatus('{{ $stepId }}') === 'completed'" x-cloak>
                                    <x-icons.circle-check width="16" height="16" />
                                </span>
                                <span x-show="getStepStatus('{{ $stepId }}') === 'incomplete'" x-cloak>
                                    <x-icons.triangle-alert width="16" height="16" />
                                </span>
                                <span x-show="getStepStatus('{{ $stepId }}') === 'active'" @if ($initialStatus !== 'active') x-cloak @endif>
                                    <x-icons.circle-dot width="16" height="16" />
                                </span>
                                <span x-show="getStepStatus('{{ $stepId }}') === 'pending'" @if ($initialStatus !== 'pending') x-cloak @endif>
                                    <x-icons.circle width="15" height="15" />
                                </span>
                            @else
                                @if ($initialStatus === 'completed')
                                    <x-icons.circle-check width="16" height="16" />
                                @elseif ($initialStatus === 'incomplete')
                                    <x-icons.triangle-alert width="16" height="16" />
                                @elseif ($initialStatus === 'active')
                                    <x-icons.circle-dot width="16" height="16" />
                                @else
                                    <x-icons.circle width="15" height="15" />
                                @endif
                            @endif
                        </span>
                        <span class="ui-sticky-stepper-label">{{ $stepLabel }}</span>
                        <span class="sr-only"
                            @if ($alpineControlled) x-text="(@js($statusLabels))[getStepStatus('{{ $stepId }}')]" @endif
                        >{{ $statusLabels[$initialStatus] ?? '' }}</span>
                    </{{ $stepTag }}>

                    @if (! $loop->last)
                        <span
                            class="ui-sticky-stepper-connector is-{{ $initialStatus }}"
                            aria-hidden="true"
                            @if ($alpineControlled)
                                :class="stepConnectorClasses('{{ $stepId }}')"
                            @endif
                        ></span>
                    @endif
                </li>
            @endforeach
        </ol>

        @if ($interactive && $alpineControlled && $showIncompleteChecklist)
            <div
                class="ui-sticky-stepper-popover"
                role="region"
                :aria-label="hoveredIncompleteStepLabel + ' checklist'"
                x-show="hoveredIncompleteChecklist.length > 0"
                x-cloak
                x-transition.opacity.duration.120ms
                :style="incompletePopoverStyle"
                @mouseenter="keepIncompleteChecklistOpen()"
                @mouseleave="scheduleHideIncompleteChecklist()"
            >
                <ul class="ui-sticky-stepper-popover-list">
                    <template x-for="item in hoveredIncompleteChecklist" :key="item.label">
                        <li
                            class="ui-sticky-stepper-popover-item"
                            :class="item.completed ? 'is-completed' : 'is-incomplete'"
                        >
                            <button
                                type="button"
                                class="ui-sticky-stepper-popover-btn"
                                @click="focusChecklistTarget(hoveredIncompleteStepId, item)"
                            >
                                <span class="ui-sticky-stepper-popover-icon" aria-hidden="true">
                                    <span x-show="item.completed">
                                        <x-icons.circle-check width="14" height="14" />
                                    </span>
                                    <span x-show="!item.completed">
                                        <x-icons.triangle-alert width="14" height="14" />
                                    </span>
                                </span>
                                <span class="ui-sticky-stepper-popover-label" x-text="item.label"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
        @endif
    </{{ $stepperTag }}>
</div>
