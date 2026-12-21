<template x-if="leasePreterminationPeriod">
    <div class="grid gap-2 mt-2">
        <p class="dd-lease-results-label">Lease Period – Pre-termination</p>
        <div class="dd-lease-summary-grid" aria-live="polite">
            <div class="dd-lease-stat is-term">
                <div class="dd-lease-stat-copy">
                    <span class="dd-lease-stat-label">Total Lease Pre-Termination</span>
                    <strong class="dd-lease-stat-value" x-text="leasePreterminationPeriod?.total"></strong>
                </div>
                <span class="dd-lease-stat-icon" aria-hidden="true"><x-icons.calendar width="22" height="22" /></span>
            </div>
            <div class="dd-lease-stat" :class="leasePreterminationPeriod?.tone">
                <div class="dd-lease-stat-copy">
                    <span class="dd-lease-stat-label">Remaining Lease Pre-termination Period</span>
                    <strong class="dd-lease-stat-value" x-text="leasePreterminationPeriod?.remaining"></strong>
                </div>
                <span class="dd-lease-stat-icon" aria-hidden="true"><x-icons.hourglass width="22" height="22" /></span>
            </div>
        </div>
    </div>
</template>
