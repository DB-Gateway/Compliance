@php
    $protoConfig = [
        'dataset' => $prototypeData,
        'steps' => \App\Support\PermitsLicensesPrototype\PrototypeFixtures::PERMIT_STEPS,
        'routes' => [
            'dashboard' => route('permits-licenses.dashboard'),
            'companyIndex' => route('permits-licenses.company-documents.index'),
            'companyShowBase' => url('/permits-licenses/company-documents'),
            'dealerIndex' => route('permits-licenses.dealer-compliance.index'),
            'dealerShowBase' => url('/permits-licenses/dealer-compliance'),
            'renewalIndex' => route('permits-licenses.renewals.index'),
            'renewalShowBase' => url('/permits-licenses/renewals'),
        ],
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Dashboard</h1>
    </x-slot:topbar-header>

    <div
        class="branch-dashboard workflow-dashboard"
        x-data="plDashboard(@js($protoConfig))"
    >
        @include('permits-licenses.prototype.partials.prototype-shell')

        <x-ui.dashboard-cards :columns="4" aria-label="Permits and Licenses summary totals">
            <x-ui.dashboard-card
                title="Dealership Compliance"
                :href="route('permits-licenses.dealer-compliance.index')"
                icon="building-2"
                tone="request"
                :pending="[
                    'label' => 'With Pending',
                    'count' => 0,
                    'x_text' => 'summary.dealersPending',
                    'href' => route('permits-licenses.dealer-compliance.index', ['queue' => 'pending']),
                ]"
                :completed="[
                    'label' => 'Up to Date',
                    'count' => 0,
                    'x_text' => 'summary.dealersReady',
                    'href' => route('permits-licenses.dealer-compliance.index'),
                ]"
            />

            <x-ui.dashboard-card
                title="Pending Requirements"
                :href="route('permits-licenses.dealer-compliance.index', ['queue' => 'pending'])"
                value="0"
                value-x-text="summary.pendingReqs"
                hint="Owned applicable items (excludes DND prereqs)"
                icon="clipboard-list"
                tone="progress"
                x-bind:class="{ 'branch-card-completed': summary.pendingReqs === 0 }"
            />

            <x-ui.dashboard-card
                title="Expiring Permits"
                :href="route('permits-licenses.dealer-compliance.index', ['queue' => 'expiring'])"
                value="0"
                value-x-text="summary.expiringPermits"
                hint="Unique active permits inside renewal window"
                icon="clock"
                tone="warning"
                x-bind:class="{ 'branch-card-completed': summary.expiringPermits === 0 }"
            />

            <x-ui.dashboard-card-stack>
                <x-ui.dashboard-card
                    title="Expired Permits"
                    :href="route('permits-licenses.renewals.index', ['window' => 'expired'])"
                    value="0"
                    value-x-text="summary.expiredPermits"
                    icon="triangle-alert"
                    tone="completed"
                    :small="true"
                    x-bind:class="{ 'branch-card-danger': summary.expiredPermits > 0 }"
                />
                <x-ui.dashboard-card
                    title="Company Doc Gaps"
                    :href="route('permits-licenses.company-documents.index', ['status' => 'Pending'])"
                    value="0"
                    value-x-text="summary.companyDocGaps"
                    icon="scroll-text"
                    tone="all"
                    :small="true"
                    x-bind:class="{ 'branch-card-completed': summary.companyDocGaps === 0 }"
                />
            </x-ui.dashboard-card-stack>
        </x-ui.dashboard-cards>

        <form class="ui-queue-filters" aria-label="Activity filters" @submit.prevent="applyFilters">
            <x-ui.input type="search" aria-label="Search activity" placeholder="Search reference or title" x-model="query" />
            <x-ui.select aria-label="Region" x-model="region">
                <option value="">All regions</option>
                @foreach ($prototypeData['filter_options']['regions'] as $region)
                    <option>{{ $region }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select aria-label="Activity type" x-model="selectedType">
                <option value="All">All types</option><option>Permits</option><option>Renewal</option>
            </x-ui.select>
            <x-ui.button type="submit" variant="navy">Filter</x-ui.button>
            <x-ui.button type="button" variant="secondary" @click="resetFilters">Reset</x-ui.button>
        </form>

        <x-ui.table caption="Recent Activity" class="workflow-activity">
            <x-slot:toolbar>
                <div class="branch-activity-heading">
                    <div class="branch-activity-controls">
                        <h2>Recent Activity</h2>
                        <nav class="branch-filters" aria-label="Activity type">
                            @foreach (['All', 'Permits', 'Renewal'] as $type)
                                <button type="button" class="req-tab-btn" @click="setType('{{ $type }}')"
                                    :class="{ 'is-active': type === '{{ $type }}' }" :aria-pressed="type === '{{ $type }}'">
                                    {{ $type }} (<span x-text="countType('{{ $type }}')"></span>)
                                </button>
                            @endforeach
                        </nav>
                    </div>
                    <button type="button" class="branch-view-all" @click="resetFilters(); showAll = true">View All Activity</button>
                </div>
            </x-slot:toolbar>
            <x-slot:head>
                <tr><th scope="col">Activity</th><th scope="col">Type</th><th scope="col" class="branch-progress-column">Activity Progress</th></tr>
            </x-slot:head>
            <template x-for="row in visibleRows" :key="row.key">
                <tr>
                    <td data-label="Activity"><div>
                        <a class="ui-table-ref" :href="row.href" x-text="row.reference"></a>
                        <p class="branch-subject" x-text="row.title"></p>
                        <p class="branch-meta"><span x-text="row.region"></span> · <time :datetime="row.at" x-text="displayTime(row.at)"></time></p>
                    </div></td>
                    <td data-label="Type" class="branch-type"><span class="ui-badge"
                        :class="row.type === 'Permits' ? 'ui-badge-info' : 'ui-badge-in-progress'" x-text="row.type"></span></td>
                    <td data-label="Activity Progress" class="branch-progress-column">
                        <div class="branch-progress" aria-label="Activity progress">
                            <template x-for="step in row.progress" :key="step.label">
                                <div class="branch-progress-step" :class="'is-' + step.state">
                                    <span class="branch-progress-label"><i aria-hidden="true"></i><span x-text="step.label"></span></span>
                                    <span class="branch-progress-state" x-text="step.status"></span>
                                </div>
                            </template>
                        </div>
                    </td>
                </tr>
            </template>
            <tr x-cloak x-show="!visibleRows.length"><td colspan="3">No activity matches these filters.</td></tr>
        </x-ui.table>
    </div>
</x-app-layout>
