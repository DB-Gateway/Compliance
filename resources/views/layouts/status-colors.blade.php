{{-- Shared status colors: blue for under review/new, orange for in progress, green for resolved, violet for closed, gray for pending/cancelled. --}}
<style>
    :root {
        --status-new: var(--ui-status-new, #174ea6);
        --status-new-bg: var(--ui-status-new-bg, #e8f0ff);
        --status-current: var(--ui-status-current, #a14812);
        --status-current-bg: var(--ui-status-current-bg, #ffeadb);
        --status-review: var(--ui-status-review, #174ea6);
        --status-review-bg: var(--ui-status-review-bg, #e8f0ff);
        --status-done: var(--ui-status-done, #08713a);
        --status-done-bg: var(--ui-status-done-bg, #e3f5e9);
        --status-closed: var(--ui-status-closed, #6d28d9);
        --status-closed-bg: var(--ui-status-closed-bg, #ede9fe);
        --status-pending: var(--ui-status-pending, #526174);
        --status-pending-bg: var(--ui-status-pending-bg, #edf1f5);
    }
    :is(.ticket-badge, .ticket-pill, .badge, .status-badge).status-open,
    .concern-badge.submitted { color: var(--status-new); background: var(--status-new-bg); }
    :is(.ticket-badge, .ticket-pill, .badge, .status-badge):is(.status-in-progress, .status-in_progress),
    .concern-badge.in_progress { color: var(--status-current); background: var(--status-current-bg); }
    :is(.ticket-badge, .ticket-pill, .badge, .status-badge).status-assigned,
    .concern-badge.under_review { color: var(--status-review); background: var(--status-review-bg); }
    :is(.ticket-badge, .ticket-pill, .badge, .status-badge).status-resolved,
    .concern-badge.resolved { color: var(--status-done); background: var(--status-done-bg); }
    :is(.ticket-badge, .ticket-pill, .badge, .status-badge).status-closed,
    .concern-badge.closed { color: var(--status-closed); background: var(--status-closed-bg); }
    :is(.ticket-badge, .ticket-pill, .badge, .status-badge).status-cancelled { color: var(--status-pending); background: var(--status-pending-bg); }
    .detail-step.done { color: var(--status-done); }
    .detail-step.done .detail-step-number { background: var(--status-done); color: #fff; }
    .detail-step.current { color: var(--status-current); }
    .detail-step.current .detail-step-number { background: var(--status-current); color: #fff; }
    .detail-step.current.step-under_review { color: var(--status-review); }
    .detail-step.current.step-under_review .detail-step-number { background: var(--status-review); }
    .detail-timeline li:before { background: var(--status-done); }
    .ticket-step.is-done { color: var(--status-done); border-color: #b8dfc6; }
    .ticket-step.is-done .ticket-step-number { color: var(--status-done); background: var(--status-done-bg); }
    .ticket-step.is-current { color: var(--status-current); border-color: #eac391; background: var(--status-current-bg); }
    .ticket-step.is-current .ticket-step-number { color: #fff; background: var(--status-current); }
    .progress-row > span:first-child::before { background: #9ba9b8; }
    .stage-current span::before { background: var(--status-current) !important; }
    .stage-done span::before { background: var(--status-done) !important; }
    .stage-current .progress-state { color: var(--status-current); background: var(--status-current-bg); }
    .stage-done .progress-state { color: var(--status-done); background: var(--status-done-bg); }
    :is(.status-active, .detail-status-active, .ab-status-active, .branch-status-active) { color: var(--status-done); background: var(--status-done-bg); }
    :is(.status-other, .detail-status-other, .ab-status-inactive, .branch-status-inactive) { color: var(--status-pending); background: var(--status-pending-bg); }
</style>
