@props(['title'])

<details {{ $attributes->class('pl-permit-history') }}>
    <summary class="pl-permit-history-summary">
        <x-icons.history width="14" height="14" />
        <span>Document History</span>
        <x-ui.badge size="sm" class="tabular-nums">{{ $count }}</x-ui.badge>
        <x-icons.chevron-down class="pl-permit-history-chevron" width="14" height="14" />
    </summary>
    <table class="pl-permit-history-table" aria-label="Previous uploads for {{ $title }}">
        <thead>
            <tr>
                <th scope="col">Filename</th>
                <th scope="col">Status</th>
                <th scope="col">Validity End Date</th>
            </tr>
        </thead>
        <tbody>{{ $slot }}</tbody>
        @if (isset($actions))
            <tfoot>
                <tr class="pl-permit-history-actions-row">
                    <td colspan="3">{{ $actions }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</details>
