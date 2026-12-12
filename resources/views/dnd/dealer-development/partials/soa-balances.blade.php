<div class="dd-soa-balances tabular-nums" x-data="{ expanded: false }" x-id="['soa-unbilled']">
    <x-ui.button type="button" variant="ghost" size="sm" icon-only class="ml-auto flex"
        aria-label="Not Yet Billed" aria-expanded="false" x-bind:aria-expanded="expanded"
        x-bind:aria-controls="$id('soa-unbilled')" @click="expanded = !expanded">
        <x-icons.chevron-down class="ui-disclosure-chevron" width="16" height="16" />
    </x-ui.button>
    <div class="dd-soa-balance-summary">
        <x-ui.disclosure-body expanded="expanded" x-bind:id="$id('soa-unbilled')">
            <dl class="dd-soa-balance-unbilled">
                <dt>Not Yet Billed</dt>
                <dd>
                    @isset($savedSoaTotals)
                        {{ $savedSoaTotals['unbilled_label'] }}
                    @else
                        <span x-text="soaTotals.unbilled === null ? '—' : formatSoaCurrency(soaTotals.unbilled)">—</span>
                    @endisset
                </dd>
            </dl>
        </x-ui.disclosure-body>
        <dl class="dd-soa-balance-remaining">
            <dt>Remaining Project Balance</dt>
            <dd>
                @isset($savedSoaTotals)
                    {{ $savedSoaTotals['remaining_label'] }}
                @else
                    <span x-text="soaTotals.remaining === null ? '—' : formatSoaCurrency(soaTotals.remaining)">—</span>
                @endisset
            </dd>
        </dl>
    </div>
</div>
