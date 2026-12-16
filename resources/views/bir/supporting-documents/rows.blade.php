<x-slot:head>
    <tr>
        <th scope="col">Reference</th>
        <th scope="col">Dealer &amp; Company</th>
        <th scope="col">Document</th>
        <th scope="col">Last Updated</th>
        <th scope="col">Status</th>
    </tr>
</x-slot:head>

@foreach ($entries as $entry)
    <tr class="dd-clickable-row" data-row-href="{{ $entry['edit_url'] }}">
        <td data-label="Reference" class="dd-ref-col">
            <a class="ui-table-ref" href="{{ $entry['edit_url'] }}">{{ $entry['reference'] }}</a>
        </td>

        <td data-label="Dealer &amp; Company">
            <div class="dd-dealer-cell">
                <span class="dd-dealer-name">{{ $entry['dealer_name'] }}</span>
                <span class="dd-dealer-company" title="{{ $entry['company_name'] }}">{{ $entry['company_name'] ?: 'Company not yet selected' }}</span>
            </div>
        </td>

        <td data-label="Document">
            <div class="dd-dealer-cell">
                <span class="dd-dealer-name">{{ $documentLabel }}</span>
                @if ($entry['file_name'])
                    <span class="dd-dealer-company" title="{{ $entry['file_name'] }}">{{ $entry['file_name'] }}</span>
                @endif
            </div>
        </td>

        <td data-label="Last Updated">
            <div class="dd-updated-cell">
                <span>{{ $entry['updated_at'] }}</span>
                @if ($entry['updated_by'])
                    <small>{{ $entry['updated_by'] }}</small>
                @endif
            </div>
        </td>
        <td data-label="Status">
            <x-ui.badge :variant="$statusBadgeVariant[$entry['status']]" size="sm" :dot="true">
                {{ $statusOptions[$entry['status']] }}
            </x-ui.badge>
        </td>
    </tr>
@endforeach
