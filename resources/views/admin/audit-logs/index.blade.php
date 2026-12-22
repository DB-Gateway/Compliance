<x-app-layout :page-title="$pageTitle">
    @php
        $hasActiveFilters = $filters['search'] !== ''
            || $filters['module'] !== ''
            || $filters['category'] !== ''
            || $filters['actor'] !== ''
            || $filters['month'] !== null
            || $filters['event'] !== null;

        $activeFilterChips = [
            'Event' => $filters['event'] !== null ? sprintf('AUD-%06d', $filters['event']) : null,
            'Search' => $filters['search'] !== '' ? $filters['search'] : null,
            'Module' => $filters['module'] !== '' ? ($moduleOptions[$filters['module']] ?? $filters['module']) : null,
            'Category' => $filters['category'] !== '' ? ($categoryOptions[$filters['category']] ?? $filters['category']) : null,
            'Performed By' => $filters['actor'] !== '' ? ($actorOptions[$filters['actor']] ?? "User #{$filters['actor']}") : null,
            'Audit Month' => $filters['month'] ?: null,
        ];
    @endphp

    <style>
        dialog.audit-drawer {
            inset: 0 0 0 auto;
            margin: 0;
            width: min(100%, 42rem);
            max-width: none;
            height: 100dvh;
            max-height: none;
            border-radius: 0;
            overflow: auto;
        }

        body:has(dialog.audit-drawer[open]) {
            overflow: hidden;
        }

        .audit-drawer .ui-dialog-body {
            max-height: none;
            overflow: visible;
        }

        .audit-diff-changed td {
            background: var(--ui-cobalt-soft);
        }

        .audit-filter-form {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 12px;
            align-items: end;
            width: 100%;
        }

        .audit-filter-search { grid-column: span 4 / span 4; }
        .audit-filter-module { grid-column: span 2 / span 2; }
        .audit-filter-category { grid-column: span 2 / span 2; }
        .audit-filter-actor { grid-column: span 2 / span 2; }
        .audit-filter-month { grid-column: span 2 / span 2; }
        .audit-filter-actions {
            grid-column: 1 / -1;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
        }

        @media (max-width: 1180px) {
            .audit-filter-search { grid-column: span 6 / span 6; }
            .audit-filter-module { grid-column: span 3 / span 3; }
            .audit-filter-category { grid-column: span 3 / span 3; }
            .audit-filter-actor { grid-column: span 6 / span 6; }
            .audit-filter-month { grid-column: span 6 / span 6; }
        }

        @media (max-width: 640px) {
            .audit-filter-form {
                grid-template-columns: 1fr;
            }

            .audit-filter-search,
            .audit-filter-module,
            .audit-filter-category,
            .audit-filter-actor,
            .audit-filter-month,
            .audit-filter-actions {
                grid-column: 1 / -1;
            }

            .audit-filter-actions {
                justify-content: stretch;
            }

            .audit-filter-actions .ui-btn {
                flex: 1 1 auto;
                min-height: 44px;
            }

            .ui-btn.audit-touch-btn,
            .ui-btn.ui-btn-file-action.audit-touch-btn {
                min-height: 44px;
            }

            .audit-drawer .ui-dialog-close {
                width: 44px;
                height: 44px;
            }
        }
    </style>

    <div class="mx-auto grid max-w-[1600px] min-w-0 gap-4">
        <x-ui.page-header
            class="mb-0"
            eyebrow="Administration"
            title="Audit Logs"
            subtitle="Review authentication, user administration, master data, and compliance workflow history across Gateway CMS."
        >
            <x-slot:actions>
                @if ($hasCreatedAt)
                    <x-ui.button type="button" variant="soft-danger" data-dialog-open="auditCleanupDialog"
                        aria-controls="auditCleanupDialog" aria-haspopup="dialog">
                        Clear audit logs
                    </x-ui.button>
                @endif
                @fragment('filter-audit-export')
                <div data-filter-region="audit-export">
                    <x-ui.export-button :href="route('admin.audit-logs.export', $exportQuery)" size="md" class="audit-touch-btn" download>
                        Export CSV
                    </x-ui.export-button>
                </div>
                @endfragment
            </x-slot:actions>
        </x-ui.page-header>

        @if (session('success'))
            <x-ui.toast :title="session('success')" />
        @elseif (session('audit_cleanup_notice'))
            <x-ui.toast variant="info" :title="session('audit_cleanup_notice')" />
        @endif

        @fragment('filter-audit-logs')
        <div data-filter-region="audit-logs" class="grid min-w-0 gap-4">
            <x-ui.dashboard-cards :columns="4" aria-label="Audit log summary">
                <x-ui.dashboard-card
                    title="All Audit Events"
                    icon="clipboard-list"
                    tone="all"
                    :value="number_format($summary['total'])"
                    :href="route('admin.audit-logs.index')"
                    :active="! $hasActiveFilters"
                    :substats="[['label' => 'Today', 'count' => number_format($summary['today']), 'state' => 'completed']]"
                />
                <x-ui.dashboard-card
                    title="Security & Access"
                    icon="shield"
                    tone="review"
                    :value="number_format($summary['security'])"
                    :href="route('admin.audit-logs.index', ['category' => 'security'])"
                    :active="$filters['category'] === 'security'"
                    hint="Sign-ins, passwords & accounts"
                />
                <x-ui.dashboard-card
                    title="Compliance Operations"
                    icon="building-2"
                    tone="resolved"
                    :value="number_format($summary['compliance'])"
                    :href="route('admin.audit-logs.index', ['category' => 'compliance'])"
                    :active="$filters['category'] === 'compliance'"
                    hint="DND, Permits & LTO workflows"
                />
                <x-ui.dashboard-card
                    title="Critical & Destructive"
                    icon="triangle-alert"
                    tone="danger"
                    :value="number_format($summary['critical'])"
                    :href="route('admin.audit-logs.index', ['category' => 'critical'])"
                    :active="$filters['category'] === 'critical'"
                    hint="Deletions, resets & exports"
                />
            </x-ui.dashboard-cards>

            @if ($filters['event'] !== null)
                <x-ui.alert variant="info" :toast-duration="0" :title="$focusedEvent ? 'Viewing Event '.$focusedEvent['reference'] : 'Filtered to a Single Audit Event'">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="m-0">
                            @if ($focusedEvent)
                                {{ $focusedEvent['action_label'] }} in {{ $focusedEvent['module'] }} — {{ $focusedEvent['description'] }}
                            @else
                                Showing results filtered to audit event #{{ $filters['event'] }}.
                            @endif
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($focusedEvent)
                                <x-ui.button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    class="audit-touch-btn"
                                    data-audit-inspect="{{ $focusedEvent['id'] }}"
                                    aria-haspopup="dialog"
                                    aria-controls="auditEventDrawer"
                                >
                                    Inspect Details
                                </x-ui.button>
                            @endif
                            <x-ui.button :href="route('admin.audit-logs.index')" size="sm" variant="secondary" class="audit-touch-btn">
                                View All Logs
                            </x-ui.button>
                        </div>
                    </div>
                </x-ui.alert>
            @endif

            <x-ui.panel title="Filters" footer-class="ui-panel-footer-compact">
                <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="audit-filter-form" aria-label="Filter audit logs">
                    <div class="audit-filter-search min-w-0">
                        <x-ui.filter-search
                            id="audit-search"
                            label="Search Audit Logs"
                            :value="$search"
                            icon="search"
                            :class="$search !== '' ? 'ui-filter-control-active' : null"
                            placeholder="Action, user, description, IP, or AUD ref…"
                        />
                    </div>

                    <div class="audit-filter-module min-w-0">
                        <x-ui.filter-select
                            id="audit-module"
                            name="module"
                            label="Module"
                            all-label="All modules"
                            :options="$moduleOptions"
                            :value="$filters['module']"
                            :highlighted="$filters['module'] !== ''"
                            icon="layout-grid"
                        />
                    </div>

                    <div class="audit-filter-category min-w-0">
                        <x-ui.filter-select
                            id="audit-category"
                            name="category"
                            label="Category"
                            all-label="All categories"
                            :options="$categoryOptions"
                            :value="$filters['category']"
                            :highlighted="$filters['category'] !== ''"
                            icon="filter"
                        />
                    </div>

                    <div class="audit-filter-actor min-w-0">
                        <x-ui.filter-select
                            id="audit-actor"
                            name="actor"
                            label="Performed By"
                            all-label="All users"
                            :options="$actorOptions"
                            :value="$filters['actor']"
                            :highlighted="$filters['actor'] !== ''"
                            icon="users"
                        />
                    </div>

                    @if ($hasCreatedAt)
                        <div class="audit-filter-month min-w-0">
                            <x-ui.field label="Audit Month" for="audit-month">
                                <x-ui.input
                                    id="audit-month"
                                    name="month"
                                    type="month"
                                    :value="$month"
                                    :class="$month ? 'ui-filter-control-active' : null"
                                />
                            </x-ui.field>
                        </div>
                    @endif

                    <div class="audit-filter-actions">
                        <x-ui.button class="whitespace-nowrap">Apply Filters</x-ui.button>
                        @if ($hasActiveFilters)
                            <x-ui.button :href="route('admin.audit-logs.index')" variant="secondary" class="whitespace-nowrap">Reset</x-ui.button>
                        @endif
                    </div>
                </form>

                @if ($hasActiveFilters)
                    <x-slot:footer>
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5" data-audit-filter-summary>
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                Showing {{ number_format($logs->total()) }} matching {{ Str::plural('event', $logs->total()) }}
                            </p>
                            <ul class="flex min-w-0 flex-wrap gap-1.5" aria-label="Active filters">
                                @foreach ($activeFilterChips as $chipLabel => $chipValue)
                                    @continue($chipValue === null || $chipValue === '')
                                    <li class="min-w-0 max-w-full">
                                        <x-ui.badge variant="info" size="sm" class="max-w-full whitespace-normal [overflow-wrap:anywhere]">
                                            <span class="font-normal">{{ $chipLabel }}</span> · {{ $chipValue }}
                                        </x-ui.badge>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </x-slot:footer>
                @endif
            </x-ui.panel>

            <x-ui.table caption="Audit log history">
                <x-slot:head>
                    <tr>
                        <th scope="col">Date &amp; Time ({{ $auditTimezone }})</th>
                        <th scope="col">Performed By</th>
                        <th scope="col">Module &amp; Activity</th>
                        <th scope="col">Details &amp; Target</th>
                        <th scope="col">Source</th>
                        <th scope="col">Inspect</th>
                    </tr>
                </x-slot:head>

                @foreach ($logs as $log)
                    @php
                        $event = $eventPayloads[(string) $log->id];
                        $changedCount = count(array_filter($event['changes'], fn (array $c) => $c['changed']));
                    @endphp
                    <tr>
                        <td data-label="Date &amp; Time">
                            <div class="min-w-0 max-w-full sm:whitespace-nowrap">
                                @if ($event['timestamp_iso'])
                                    <time datetime="{{ $event['timestamp_iso'] }}" class="block font-semibold tabular-nums text-[var(--ui-ink-strong)]">
                                        {{ $event['timestamp_display'] }}
                                    </time>
                                @else
                                    <span class="block text-[var(--ui-ink-muted)]">—</span>
                                @endif
                                <span class="mt-0.5 block font-mono text-[11px] text-[var(--ui-ink-subtle)]">{{ $event['reference'] }}</span>
                            </div>
                        </td>

                        <td data-label="Performed By">
                            <div class="flex min-w-0 max-w-full items-center justify-end gap-2 sm:justify-start">
                                <span aria-hidden="true" class="hidden h-8 w-8 shrink-0 place-items-center rounded-full bg-[var(--ui-navy-700)] text-xs font-bold text-white sm:grid">
                                    {{ Str::upper(Str::substr($event['actor_name'], 0, 1)) }}
                                </span>
                                <span class="min-w-0 break-words">
                                    <span class="block font-semibold text-[var(--ui-ink-strong)]">{{ $event['actor_name'] }}</span>
                                    <span class="block text-xs text-[var(--ui-ink-muted)]">
                                        @if ($event['actor_username'])
                                            {{ '@' . $event['actor_username'] }}@if ($event['actor_role']) · {{ $event['actor_role'] }}@endif
                                        @else
                                            System Process
                                        @endif
                                    </span>
                                </span>
                            </div>
                        </td>

                        <td data-label="Module &amp; Activity">
                            <div class="flex min-w-0 max-w-full flex-col items-end gap-1 sm:items-start">
                                <x-ui.badge :variant="$event['badge_variant']" dot class="max-w-full whitespace-normal text-left">
                                    {{ $event['action_label'] }}
                                </x-ui.badge>
                                <span class="text-xs font-medium text-[var(--ui-ink-muted)]">{{ $event['module'] }}</span>
                            </div>
                        </td>

                        <td data-label="Details &amp; Target">
                            <div class="min-w-0 max-w-full space-y-1 sm:max-w-md">
                                <p class="m-0 break-words text-[var(--ui-ink)]">{{ $event['description'] }}</p>
                                @if ($event['subject_label'] || $changedCount > 0)
                                    <div class="flex flex-wrap items-center justify-end gap-1.5 text-[11px] text-[var(--ui-ink-subtle)] sm:justify-start">
                                        @if ($event['subject_label'])
                                            <span class="inline-flex max-w-full items-center break-all rounded bg-[var(--ui-surface-subtle)] px-1.5 py-0.5 font-mono text-[11px] text-[var(--ui-ink-muted)] ring-1 ring-inset ring-[var(--ui-border)]">
                                                {{ $event['subject_label'] }}
                                            </span>
                                        @endif
                                        @if ($changedCount > 0)
                                            <span>{{ $changedCount }} {{ Str::plural('field', $changedCount) }} recorded</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </td>

                        <td data-label="Source">
                            <div class="min-w-0 max-w-full sm:whitespace-nowrap">
                                <span class="block break-all font-mono text-xs text-[var(--ui-ink)]">{{ $event['ip_address'] ?: '—' }}</span>
                                @if ($event['user_agent_summary'])
                                    <span class="mt-0.5 block break-words text-[11px] text-[var(--ui-ink-subtle)]">{{ $event['user_agent_summary'] }}</span>
                                @endif
                            </div>
                        </td>

                        <td data-label="Inspect">
                            <div class="flex justify-end sm:justify-start">
                                <x-ui.button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    class="audit-touch-btn"
                                    data-audit-inspect="{{ $log->id }}"
                                    aria-haspopup="dialog"
                                    aria-controls="auditEventDrawer"
                                    aria-label="Inspect details for {{ $event['reference'] }}"
                                >
                                    <x-slot:icon><x-icons.eye width="14" height="14" /></x-slot:icon>
                                    Details
                                </x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach

                @if ($logs->isEmpty())
                    <x-slot:empty>
                        @if ($hasActiveFilters)
                            <div class="space-y-2">
                                <p class="m-0 font-semibold text-[var(--ui-ink-strong)]">No audit log entries match the selected filters.</p>
                                <p class="m-0 text-xs text-[var(--ui-ink-muted)]">Try broadening your search, changing the module, or clearing active filters.</p>
                                <div class="pt-1">
                                    <x-ui.button :href="route('admin.audit-logs.index')" variant="secondary" size="sm" class="audit-touch-btn">
                                        Clear Filters
                                    </x-ui.button>
                                </div>
                            </div>
                        @else
                            <p class="m-0">No audit log entries have been recorded yet.</p>
                        @endif
                    </x-slot:empty>
                @endif

                @if ($logs->hasPages())
                    <x-slot:pagination>{{ $logs->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>

            <script type="application/json" id="audit-events-data">@json($eventPayloads)</script>
        </div>
        @endfragment
    </div>

    @if ($hasCreatedAt)
        @include('admin.audit-logs.cleanup-dialogs')
    @endif

    <x-ui.dialog id="auditEventDrawer" eyebrow="Audit Trail Inspection" title="Event Details" size="lg" class="audit-drawer">
        <div class="sr-only" role="status" aria-live="polite" data-audit-drawer-status></div>

        <div class="grid gap-5">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] px-4 py-3">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <span data-audit-field="action_badge" class="ui-badge ui-badge-neutral">Event</span>
                    <span data-audit-field="module" class="text-xs font-semibold text-[var(--ui-ink-muted)]">—</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span data-audit-field="reference" class="font-mono text-xs font-bold text-[var(--ui-ink-strong)]">AUD-000000</span>
                    <x-ui.button type="button" variant="secondary" size="sm" class="audit-touch-btn" data-audit-copy-ref="1" data-copy-text="">
                        <x-slot:icon><x-icons.copy width="13" height="13" /></x-slot:icon>
                        <span data-copy-label>Copy Ref</span>
                    </x-ui.button>
                </div>
            </div>

            <div>
                <h3 class="m-0 text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Summary</h3>
                <p data-audit-field="description" class="mt-1.5 break-words text-sm leading-relaxed text-[var(--ui-ink-strong)]">—</p>
            </div>

            <dl class="m-0 grid gap-3 rounded-lg border border-[var(--ui-border)] bg-white p-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Timestamp</dt>
                    <dd data-audit-field="timestamp" class="m-0 mt-1 text-xs font-semibold tabular-nums text-[var(--ui-ink-strong)]">—</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Performed By</dt>
                    <dd data-audit-field="actor" class="m-0 mt-1 break-words text-xs font-semibold text-[var(--ui-ink-strong)]">—</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Actor Role</dt>
                    <dd data-audit-field="actor_role" class="m-0 mt-1 text-xs text-[var(--ui-ink)]">—</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Target Record</dt>
                    <dd data-audit-field="subject" class="m-0 mt-1 break-all font-mono text-xs text-[var(--ui-ink)]">—</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Action Key</dt>
                    <dd data-audit-field="action_key" class="m-0 mt-1 break-all font-mono text-xs text-[var(--ui-ink)]">—</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">IP Address</dt>
                    <dd data-audit-field="ip_address" class="m-0 mt-1 break-all font-mono text-xs text-[var(--ui-ink)]">—</dd>
                </div>
                <div class="min-w-0 sm:col-span-2">
                    <dt class="text-[11px] font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Client / User Agent</dt>
                    <dd class="m-0 mt-1 space-y-1">
                        <span data-audit-field="client_summary" class="block text-xs font-semibold text-[var(--ui-ink-strong)]">—</span>
                        <span data-audit-field="user_agent_raw" class="block break-all font-mono text-[11px] text-[var(--ui-ink-muted)]">—</span>
                    </dd>
                </div>
            </dl>

            <div>
                <h3 class="m-0 mb-2 text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Recorded Field Changes</h3>
                <div data-audit-changes-wrap class="overflow-hidden rounded-lg border border-[var(--ui-border)]" hidden>
                    <div class="ui-table-wrap">
                        <table class="ui-table ui-table-stacked">
                            <thead>
                                <tr>
                                    <th scope="col">Field</th>
                                    <th scope="col">Previous</th>
                                    <th scope="col">New</th>
                                </tr>
                            </thead>
                            <tbody data-audit-changes-body></tbody>
                        </table>
                    </div>
                </div>
                <p data-audit-changes-empty class="m-0 rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-[var(--ui-surface-subtle)] px-4 py-3 text-xs text-[var(--ui-ink-muted)]">
                    No field-level state changes were recorded for this event.
                </p>
            </div>
        </div>

        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" class="audit-touch-btn" data-dialog-close>Close</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</x-app-layout>
