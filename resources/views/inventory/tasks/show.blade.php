@php
    $site = $accreditation->site;
    $dealerClosed = config('compliance.features.dealer_operational_status') && $site->isDealerClosed();
    $completed = $historicalTask || $hasSignedFile;
    $canRestoreFile = $historicalTask && ! $hasSignedFile && $task->completed_at;
    $version = $task->version ?? 0;
    if (! $completed) {
        $templateRows = 40;
        $blank = array_fill_keys(array_keys($headers), '');
        $placeholders = [
            'make' => 'Vehicle make',
            'engine_number' => 'Engine number',
            'chassis_number' => 'Chassis number',
            'sticker_number' => 'Sticker / CSR number',
        ];
        $oldInput = old();
        $oldUnits = $oldInput['units'] ?? null;
        $units = $task->units ?? [];
        if (is_array($oldUnits)) {
            $units = array_map(
                fn (array $row): array => array_replace($blank, array_filter(array_intersect_key($row, $blank), 'is_string')),
                array_values(array_filter($oldUnits, 'is_array')),
            );
        }
        $rows = array_pad($units, $templateRows, $blank);
        $hasOldName = array_key_exists('submitter_name', $oldInput);
        $hasOldDesignation = array_key_exists('designation', $oldInput);
        $submitterName = $hasOldName ? $oldInput['submitter_name'] : $task->submitter_name;
        $designation = $hasOldDesignation ? $oldInput['designation'] : $task->designation;
        $restoreDraft = is_array($oldUnits) || $hasOldName || $hasOldDesignation;
    }
@endphp

<x-app-layout page-title="Unsold Units">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Unsold Units</h1>
    </x-slot:topbar-header>

    <x-ui.document-reads section="inventory" :record="$site->id" :cycle="$task->renewal_cycle" />
    <div id="inventory-task" class="grid gap-4"
        @unless ($completed || $dealerClosed)
            x-data="inventoryWorksheet(@js($restoreDraft), @js($rows), @js($blank), @js($placeholders), @js($errors->getMessages()))"
        @endunless>
        @if ($dealerClosed)
            <div class="ui-alert ui-alert-warning" role="status"><div class="ui-alert-content">Dealer closed. This request is paused; existing records remain available.</div></div>
        @endif
        <header class="dr-overview pl-dealer-overview">
            <div class="flex items-center justify-between gap-4">
                <div class="flex min-w-0 items-center gap-3">
                    <x-ui.button :href="route('inventory.tasks.index')" variant="secondary" size="sm" :icon-only="true"
                        aria-label="Back to Unsold Units" title="Back to Unsold Units">
                        <x-icons.arrow-left width="16" height="16" aria-hidden="true" />
                    </x-ui.button>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="pl-overview-title">{{ $site->operating_name }}</h2>
                            <span class="dr-site-chip">{{ $site->reference_code }}</span>
                            @if ($task->renewal_cycle > 1 || $historicalTask)
                                <span class="dr-site-chip">Renewal cycle {{ $task->renewal_cycle }}</span>
                            @endif
                            <x-ui.badge :variant="$completed ? 'approved' : 'in-progress'" size="sm" dot>{{ $completed ? 'Completed' : 'Pending' }}</x-ui.badge>
                        </div>
                        <p>{{ $site->company?->legal_name }}</p>
                    </div>
                </div>

                @if (! $completed && ! $dealerClosed)
                    <div class="flex shrink-0 items-center gap-2">
                        <x-ui.button type="button" variant="secondary" data-dialog-open="inventory-import"
                            aria-haspopup="dialog" x-bind:disabled="dirty">
                            <x-slot:icon><x-icons.upload width="15" height="15" /></x-slot:icon>
                            Import Data
                        </x-ui.button>
                        <form method="POST" action="{{ route('inventory.tasks.export', $taskParameters) }}"
                            @submit.prevent="exportPdf($el)" x-bind:aria-busy="exporting">
                            @csrf
                            <input type="hidden" name="version" value="{{ $version }}">
                            <x-ui.button type="submit" variant="secondary" x-bind:disabled="dirty"
                                x-bind:aria-disabled="exporting" aria-haspopup="dialog" aria-controls="viewCurrentFileDialog">
                                <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                                <span x-text="exporting ? 'Exporting…' : 'Export PDF'">Export PDF</span>
                            </x-ui.button>
                        </form>
                        <x-ui.button type="button" variant="danger" data-dialog-open="inventory-upload-signed"
                            aria-haspopup="dialog" x-bind:disabled="dirty">
                            <x-slot:icon><x-icons.upload width="15" height="15" /></x-slot:icon>
                            Upload Signed Form
                        </x-ui.button>
                    </div>
                @elseif ($canRestoreFile && ! $dealerClosed)
                    <x-ui.button type="button" variant="secondary" data-dialog-open="inventory-upload-signed" aria-haspopup="dialog">
                        Restore Signed PDF
                    </x-ui.button>
                @endif
            </div>
            @unless ($completed || $dealerClosed)
                <div role="status">
                    <p class="text-right" x-cloak x-show="dirty">Save your changes before importing, exporting, or uploading.</p>
                </div>
            @endunless
        </header>

        @if (session('success'))
            <x-ui.toast variant="success">{{ session('success') }}</x-ui.toast>
        @endif
        @if ($errors->any())
            <x-ui.toast variant="error" title="Review the worksheet" :messages="$errors->all()" :duration="0" />
        @endif
        @if (session('skippedRows'))
            <x-ui.toast variant="warning" title="Rows skipped during import" :duration="0">
                <div class="max-h-36 overflow-auto">
                    @foreach (session('skippedRows') as $number => $reason)
                        <p>Row {{ $number }} · {{ $reason }}</p>
                    @endforeach
                </div>
            </x-ui.toast>
        @endif

        @if ($dealerClosed && ! $completed)
            <x-ui.panel title="Unsold Units" variant="dossier">
                <p>Submitter: {{ $task->submitter_name ?: 'Not recorded' }} · Designation: {{ $task->designation ?: 'Not recorded' }}</p>
                <x-ui.table caption="Saved unsold units">
                    <x-slot:head><tr>@foreach ($headers as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></x-slot:head>
                    @forelse ($task->units ?? [] as $unit)
                        <tr>@foreach ($headers as $key => $label)<td>{{ $unit[$key] ?? '' }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($headers) }}">No saved units.</td></tr>
                    @endforelse
                </x-ui.table>
            </x-ui.panel>
        @elseif ($completed)
            @include('inventory.tasks.completed-summary')
        @else
            @if ($task->completed_at)
                <x-ui.alert variant="warning" title="Signed PDF unavailable">
                    Upload the signed PDF again to restore the completed document.
                </x-ui.alert>
            @endif
            @include('sales-support.applications.partials.feedback-toast', ['toastSource' => 'pageToast'])
            @include('inventory.tasks.worksheet')

            <x-ui.dialog id="inventory-import" title="Import Data">
                <form method="POST" action="{{ route('inventory.tasks.import', $taskParameters) }}"
                    enctype="multipart/form-data" id="inventory-import-form">
                    @csrf
                    <input type="hidden" name="version" value="{{ $version }}">
                    <label class="ui-field-label" for="inventory-workbook">Inventory workbook (.xlsx)</label>
                    <x-ui.input type="file" name="workbook" id="inventory-workbook" accept=".xlsx" required />
                </form>
                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" form="inventory-import-form">Import Data</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
        @endif

        @if (! $dealerClosed && (! $completed || $canRestoreFile))
            <x-ui.dialog id="inventory-upload-signed" title="Upload Signed Form">
                <form method="POST" action="{{ route('inventory.tasks.upload', $taskParameters) }}"
                    enctype="multipart/form-data" id="inventory-upload-form" class="grid gap-3">
                    @csrf
                    <input type="hidden" name="version" value="{{ $version }}">
                    <div>
                        <label class="ui-field-label" for="inventory-signed">Signed document (PDF, up to 10 MB)</label>
                        <x-ui.input type="file" id="inventory-signed" name="signed_pdf" accept=".pdf,application/pdf" required />
                    </div>
                    <label class="flex items-start gap-2">
                        <input class="ui-checkbox" type="checkbox" name="signed_confirmation" value="1" required />
                        I confirm this is the signed PDF for the current worksheet.
                    </label>
                </form>
                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="danger" form="inventory-upload-form">Upload Signed Form</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
        @endif

        @if ((! $dealerClosed && ! $completed) || $hasSignedFile)
            @include('permits-licenses.corporate-documents.preview')
        @endif
    </div>
</x-app-layout>
