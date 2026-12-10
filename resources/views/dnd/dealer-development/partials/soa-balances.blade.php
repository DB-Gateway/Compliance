<dl class="dd-soa-balances tabular-nums">
    @foreach (['unbilled' => 'Not Yet Billed', 'remaining' => 'Remaining Project Balance'] as $key => $label)
        <div @class(['dd-soa-balance-unbilled' => $key === 'unbilled'])>
            <dt>{{ $label }}</dt>
            @isset($savedSoaTotals)
                <dd>{{ $savedSoaTotals[$key.'_label'] }}</dd>
            @else
                <dd x-text="soaTotals.{{ $key }} === null ? '—' : formatSoaCurrency(soaTotals.{{ $key }})">—</dd>
            @endisset
        </div>
    @endforeach
</dl>
