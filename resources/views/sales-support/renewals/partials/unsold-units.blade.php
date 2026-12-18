@php
    $signedFile = $saved->get('unsold_units')['files'][0] ?? null;
    $documents = [[
        'key' => 'unsold_units',
        'available' => (bool) $signedFile,
        'completes_requirement' => (bool) $signedFile,
        'title' => 'Signed Unsold-Unit Document',
        'pending_label' => 'Waiting for document',
        'file_name' => $signedFile['name'] ?? null,
        'download_url' => $signedFile['url'] ?? null,
        'preview_url' => $signedFile ? $signedFile['url'].(str_contains($signedFile['url'], '?') ? '&' : '?').'preview=1' : null,
    ]];
@endphp

@if ($signedFile)
    <x-ui.document-reads section="signed" :record="$accreditation->site_id" :cycle="$renewalCycle" />
@endif
@include('sales-support.renewals.partials.unsold-units-table')

@if (! $completedRenewal && ! $signedFile && ! ($dealerClosed ?? false) && config('compliance.features.inventory'))
    <div class="pl-permit-actions-row mt-4">
        @if ($inventoryTask?->requested_at)
            <p class="ui-field-hint">Inventory was notified on {{ $inventoryTask->requested_at->timezone(config('compliance.sla.timezone'))->format('M j, Y') }}.</p>
        @else
            <form method="POST" action="{{ route('sales-support.renewals.notify-inventory', ['accreditation' => $accreditation, 'cycle' => $renewalCycle]) }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" size="sm">
                    <x-slot:icon><x-icons.bell width="15" height="15" /></x-slot:icon>
                    Notify Inventory
                </x-ui.button>
            </form>
        @endif
    </div>
@endif
