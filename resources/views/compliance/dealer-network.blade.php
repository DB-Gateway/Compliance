<x-app-layout :page-title="$pageTitle">
    <style>
        .coverage { max-width: 1600px; margin: 0 auto; color: var(--ui-ink-strong, #0b2447); font-family: var(--ui-font-sans); }
        .coverage-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 16px; margin-top: 16px; }
        .coverage-card, .coverage-panel { background: #fff; border: 1px solid var(--ui-border, #dce6f2); border-radius: 12px; }
        .coverage-card { display: flex; align-items: center; gap: 16px; padding: 18px 20px; }
        .coverage-icon { display: grid; place-items: center; flex: 0 0 44px; height: 44px; border-radius: 10px; color: #246bfd; background: #eef4ff; }
        .coverage-card h2 { margin: 0; font-size: 1rem; font-weight: 700; line-height: 1.35; }
        .coverage-card p { margin: 4px 0 0; color: var(--ui-ink-muted, #526482); font-size: 0.75rem; line-height: 1.5; }
        .coverage-panel { margin-top: 18px; container-type: inline-size; }
        .coverage-panel-header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; padding: 14px 18px; border-bottom: 1px solid var(--ui-border, #dce6f2); }
        .coverage-panel-header h2 { margin: 0; font-size: 1rem; font-weight: 800; }
        .coverage-columns { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: 16px; padding: 16px 18px; }
        @container (min-width: 38rem) { .coverage-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; } }
        @container (min-width: 57rem) { .coverage-columns { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 24px; } }
        .coverage-area h3 { margin: 0 0 8px; font-size: 0.875rem; font-weight: 700; }
        .coverage-list { list-style: none; margin: 0; padding: 0; }
        .coverage-list li {
            display: grid;
            grid-template-columns: minmax(0, 1fr) fit-content(55%);
            align-items: baseline;
            column-gap: 10px;
            min-height: 30px;
            padding: 6px 0;
            border-bottom: 1px solid var(--ui-divider, #e8eef6);
        }
        .coverage-list li > span { font-size: 12.5px; line-height: 1.4; }
        .coverage-list small { color: #547a9a; font-size: 11.5px; line-height: 1.4; text-align: right; }
        .coverage-empty { color: var(--ui-ink-muted, #526482); font-size: 0.8125rem; }
    </style>

    <div class="coverage">
        <x-ui.page-header
            eyebrow="DEALERS NETWORK DEVELOPMENT"
            title="Dealer Network"
        >
            <x-slot:badge>
                <x-ui.badge variant="new" :dot="true">
                    {{ $scopedToArea ? 'Assigned Area' : 'All Areas' }}
                </x-ui.badge>
            </x-slot:badge>
        </x-ui.page-header>

        <div class="coverage-cards">
            @foreach ($areas as $area)
                @php $brandCount = $area->branches->flatMap->brands->unique('id')->count(); @endphp
                <section class="coverage-card" aria-label="{{ $area->name }} network summary">
                    <span class="coverage-icon" aria-hidden="true"><x-icons.map-pin /></span>
                    <div>
                        <h2>{{ $area->name }}</h2>
                        <p>{{ $area->branches->count() }} {{ \Illuminate\Support\Str::plural('branch', $area->branches->count()) }} · {{ $brandCount }} {{ \Illuminate\Support\Str::plural('brand', $brandCount) }}</p>
                    </div>
                </section>
            @endforeach
        </div>

        <section class="coverage-panel" aria-labelledby="dealerNetworkHeading">
            <div class="coverage-panel-header">
                <h2 id="dealerNetworkHeading">Active Dealership Directory</h2>
                <x-ui.badge variant="pending">Read Only</x-ui.badge>
            </div>
            <div class="coverage-columns">
                @forelse ($areas as $area)
                    <section class="coverage-area">
                        <h3>{{ $area->name }}</h3>
                        <ul class="coverage-list">
                            @forelse ($area->branches as $branch)
                                @php
                                    $brandNames = $branch->brands->pluck('name')->join(', ') ?: $branch->brand;
                                    $city = config('branch-coverage-cities')[$branch->code] ?? null;
                                    $details = collect([$brandNames, $city])->filter()->join(' · ');
                                @endphp
                                <li>
                                    <span>{{ $branch->name }}</span>
                                    @if ($details !== '')
                                        <small>{{ $details }}</small>
                                    @endif
                                </li>
                            @empty
                                <li class="coverage-empty">No active branches in this area.</li>
                            @endforelse
                        </ul>
                    </section>
                @empty
                    <p class="coverage-empty">No areas available.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
