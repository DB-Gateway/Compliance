<aside id="lto-lifecycle-rail" class="pl-lifecycle-rail" aria-label="LTO Processing Lifecycle">
    <div class="pl-lifecycle-head">
        <div class="pl-lifecycle-pills">
            <span class="pl-lifecycle-tag">LTO LIFECYCLE</span>
            <span class="ui-badge ui-badge-sm" :class="overallStatus.badgeClass" x-text="overallStatus.label">PENDING</span>
        </div>

        <h2 class="pl-lifecycle-title">Processing Lifecycle</h2>

        <div class="pl-lifecycle-sub">
            <span x-text="completedStepsCount + ' of ' + lifecycleSteps.length + ' steps'">0 of 4 steps</span>
            <strong class="text-[var(--ui-ink-strong)]" x-text="completionPercent + '%'">0%</strong>
        </div>

        <div
            class="pl-lifecycle-bar"
            role="progressbar"
            :aria-valuenow="completionPercent"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-label="LTO application progress"
        >
            <div
                class="pl-lifecycle-bar-fill"
                :class="{ 'is-complete': completedStepsCount === lifecycleSteps.length }"
                :style="'width: ' + completionPercent + '%'"
            ></div>
        </div>
    </div>

    <ol class="pl-lifecycle-list">
        <template x-for="step in lifecycleSteps" :key="step.id">
            <li class="pl-lifecycle-item" :data-lifecycle-step="step.id">
                <span
                    class="pl-lifecycle-node"
                    :class="{
                        'is-completed': step.status === 'completed',
                        'is-incomplete': step.status === 'incomplete' && activeLifecycleStep !== step.id,
                        'is-active': activeLifecycleStep === step.id && step.status !== 'completed',
                        'is-pending': step.status === 'pending' && activeLifecycleStep !== step.id
                    }"
                    aria-hidden="true"
                >
                    <span x-show="step.status === 'completed'" x-cloak>
                        <x-icons.check width="15" height="15" />
                    </span>
                    <span x-show="step.status !== 'completed'" class="pl-lifecycle-dot"></span>
                </span>

                <div
                    class="pl-lifecycle-card"
                    :class="{ 'is-selected': activeLifecycleStep === step.id }"
                >
                    <button
                        type="button"
                        class="pl-lifecycle-card-trigger"
                        @click="focusLifecycleStep(step.id, step.anchor)"
                    >
                        <span class="pl-lifecycle-step-title" x-text="'Step ' + step.stepNumber + ': ' + step.title"></span>
                        <span
                            class="ui-badge ui-badge-sm shrink-0"
                            :class="stepBadgeClass(step.status)"
                            x-text="stepBadgeLabel(step.status)"
                        ></span>
                    </button>

                    <p
                        class="m-0 text-xs text-[var(--ui-ink-muted)]"
                        x-show="step.status === 'pending' && activeLifecycleStep !== step.id"
                        x-text="step.progressSummary"
                    ></p>

                    <div
                        class="pl-lifecycle-kv"
                        x-show="step.summaryRows.length > 0 && (activeLifecycleStep === step.id || step.status === 'completed' || step.status === 'incomplete')"
                    >
                        <template x-for="row in step.summaryRows" :key="row.label">
                            <div class="pl-lifecycle-kv-row">
                                <span class="pl-lifecycle-kv-label" x-text="row.label"></span>
                                <span
                                    class="pl-lifecycle-kv-val"
                                    :class="{
                                        'is-done': row.tone === 'done',
                                        'is-warn': row.tone === 'warn',
                                        'is-danger': row.tone === 'danger',
                                        'is-muted': row.tone === 'muted'
                                    }"
                                    x-text="row.value"
                                ></span>
                            </div>
                        </template>
                    </div>

                    <span class="pl-lifecycle-time" x-show="step.status === 'completed' && step.completedAt" x-cloak>
                        <x-icons.clock width="12" height="12" aria-hidden="true" />
                        <span x-text="step.completedAt"></span>
                    </span>
                </div>
            </li>
        </template>
    </ol>
</aside>
