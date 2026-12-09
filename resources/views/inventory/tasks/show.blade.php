@php
    $site = $accreditation->site;
    $completed = (bool) $task->completed_at;
    $version = $task->version ?? 0;
    $templateRows = 40;
    $blank = array_fill_keys(array_keys($headers), '');
    $placeholders = [
        'make' => 'Vehicle make',
        'engine_number' => 'Engine number',
        'chassis_number' => 'Chassis number',
        'sticker_number' => 'Sticker / CSR number',
    ];
    $oldInput = $completed ? [] : old();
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
@endphp

<x-app-layout page-title="Unsold Units">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Unsold Units</h1>
    </x-slot:topbar-header>

    <div class="grid gap-4"
        x-data="inventoryWorksheet(@js($restoreDraft), @js($rows), @js($blank), @js($placeholders), @js($errors->getMessages()))">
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
                            <x-ui.badge :variant="$completed ? 'approved' : 'in-progress'" size="sm" dot>{{ $completed ? 'Completed' : 'Pending' }}</x-ui.badge>
                        </div>
                        <p>{{ $site->company?->legal_name }}</p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    @if ($completed)
                        <x-ui.button :href="route('inventory.tasks.file', $accreditation)" variant="secondary">
                            <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                            Download signed PDF
                        </x-ui.button>
                    @else
                        <x-ui.button type="button" variant="secondary" data-dialog-open="inventory-import"
                            aria-haspopup="dialog" x-bind:disabled="dirty">
                            <x-slot:icon><x-icons.upload width="15" height="15" /></x-slot:icon>
                            Import Data
                        </x-ui.button>
                        <form method="POST" action="{{ route('inventory.tasks.export', $accreditation) }}"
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
                    @endif
                </div>
            </div>
            @unless ($completed)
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

        @unless ($completed)
            @include('sales-support.applications.partials.feedback-toast', ['toastSource' => 'pageToast'])
        @endunless

        <x-ui.panel class="inventory-worksheet-panel" flush aria-labelledby="inventory-form-title">
            @unless ($completed)
                <x-slot:header>
                    <div class="flex w-full justify-end">
                        <x-ui.button type="submit" form="inventory-worksheet" size="sm">Save Changes</x-ui.button>
                    </div>
                </x-slot:header>
            @endunless

            <form id="inventory-worksheet" class="inventory-worksheet"
                method="POST" action="{{ route('inventory.tasks.save', $accreditation) }}"
                @unless ($completed)
                    x-ref="worksheet"
                    x-effect="placeholderRow = rows.findLastIndex(row => hasUnitValues(row)) + 1"
                    @input="worksheetInput($event.target)"
                    @invalid.capture="showValidationToast($event)"
                    @submit="validateWorksheet($event)"
                    @if ($errors->any()) x-init="$nextTick(() => focusInvalidField())" @endif
                @endunless
            >
                @csrf
                <input type="hidden" name="version" value="{{ $version }}">

                <h2 id="inventory-form-title" class="inventory-worksheet-title">
                    ESTIMATE OF ANNUAL PRODUCTION, IMPORTATION (FOR MAI) AND<br>
                    INVENTORY OF UNSOLD MOTOR VEHICLES (FOR DEALERS)<br>
                    AS OF DECEMBER 31 OF THE IMMEDIATELY PRECEEDING YEAR
                </h2>

                <table class="inventory-worksheet-table inventory-worksheet-estimates" aria-labelledby="inventory-estimates-title">
                    <colgroup>
                        <col class="inventory-worksheet-estimate-label">
                        <col>
                    </colgroup>
                    <thead>
                        <tr>
                            <th colspan="2" id="inventory-estimates-title" class="inventory-worksheet-section-title">
                                ESTIMATE OF ANNUAL PRODUCTION, IMPORTATION (FOR MAI)
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row"><span class="inventory-worksheet-number">1</span>ESTIMATED ANNUAL PRODUCTION</th>
                            <td></td>
                        </tr>
                        <tr>
                            <th scope="row"><span class="inventory-worksheet-number">2</span>ESTIMATED IMPORTATION</th>
                            <td></td>
                        </tr>
                    </tbody>
                </table>

                <table class="inventory-worksheet-table inventory-worksheet-units" aria-labelledby="inventory-units-title">
                    <colgroup>
                        <col class="inventory-worksheet-make">
                        <col class="inventory-worksheet-serial" span="2">
                        <col>
                    </colgroup>
                    <thead>
                        <tr>
                            <th colspan="4" id="inventory-units-title" class="inventory-worksheet-section-title">
                                INVENTORY OF UNSOLD MOTOR VEHICLES (FOR DEALERS)
                            </th>
                        </tr>
                        <tr class="inventory-worksheet-columns">
                            @foreach ($headers as $key => $label)
                                <th scope="col">
                                    @if ($key === 'sticker_number')
                                        Conduction Sticker /<br>CSR Number
                                    @else
                                        {{ $label }}
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody x-ref="unitRows">
                        @if ($completed)
                            @foreach ($rows as $row)
                                <tr>
                                    @foreach ($headers as $key => $label)
                                        <td>
                                            @if ($key === 'make')
                                                <div class="inventory-worksheet-make-cell">
                                                    <span class="inventory-worksheet-number">{{ $loop->parent->iteration }}</span>
                                                    <span class="inventory-worksheet-value">
                                                        {{ $loop->parent->first && $units === [] ? 'No unsold motor vehicles' : ($row[$key] ?? '') }}
                                                    </span>
                                                </div>
                                            @else
                                                <span class="inventory-worksheet-value">{{ $row[$key] ?? '' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @else
                            <template x-for="(row, index) in rows" :key="index">
                                <tr>
                                    @foreach ($headers as $key => $label)
                                        <td>
                                            @if ($key === 'make')
                                                <div class="inventory-worksheet-make-cell">
                                                    <span class="inventory-worksheet-number" aria-hidden="true" x-text="index + 1"></span>
                                            @endif

                                            <x-ui.input @class(['inventory-worksheet-input', 'inventory-worksheet-required' => $key === 'chassis_number'])
                                                x-bind:name="'units[' + index + '][{{ $key }}]'"
                                                x-model="row.{{ $key }}"
                                                x-bind:aria-label="'{{ $label }}, row ' + (index + 1)"
                                                x-bind:placeholder="index === placeholderRow ? placeholders.{{ $key }} : null"
                                                x-bind:aria-required="{{ $key === 'chassis_number' ? 'hasUnitValues(row)' : 'false' }}"
                                                x-bind:aria-invalid="Boolean(fieldError('units.' + index + '.{{ $key }}'))"
                                                x-bind:aria-describedby="fieldError('units.' + index + '.{{ $key }}') ? 'inventory-unit-' + index + '-{{ $key }}-error' : null"
                                                pattern="[^\x00-\x1F\x7F]*"
                                                maxlength="60" />

                                            @if ($key === 'make')
                                                    <button type="button" class="inventory-worksheet-remove" x-cloak
                                                        x-show="index >= {{ $templateRows }} || Object.values(row).some(Boolean)"
                                                        x-bind:aria-label="'Remove row ' + (index + 1)"
                                                        title="Remove row"
                                                        @click="removeRow(index, {{ $templateRows }}, $el.closest('tbody'))">
                                                        <x-icons.trash-2 width="14" height="14" aria-hidden="true" />
                                                    </button>
                                                </div>
                                            @endif
                                            <p class="ui-field-error inventory-worksheet-error" x-cloak
                                                x-bind:id="'inventory-unit-' + index + '-{{ $key }}-error'"
                                                x-show="fieldError('units.' + index + '.{{ $key }}')"
                                                x-text="fieldError('units.' + index + '.{{ $key }}')"></p>
                                        </td>
                                    @endforeach
                                </tr>
                            </template>
                        @endif
                    </tbody>
                </table>

                <div class="inventory-worksheet-row-note">
                    <p>* Add row/s if necessary</p>
                    @unless ($completed)
                        <x-ui.button type="button" variant="secondary" size="sm"
                            x-bind:disabled="rows.length >= {{ $maxUnits }}"
                            @click="
                                rows.push({...blank});
                                dirty = true;
                                $nextTick(() => $refs.unitRows.rows[rows.length - 1].querySelector('input').focus());
                            ">
                            <x-slot:icon><x-icons.plus width="15" height="15" /></x-slot:icon>
                            Add Row
                        </x-ui.button>
                    @endunless
                </div>

                <fieldset class="inventory-worksheet-submitter">
                    <legend>Submitted by:</legend>
                    <div class="inventory-worksheet-signatures">
                        <div>
                            <x-ui.input id="inventory-name" name="submitter_name" class="inventory-worksheet-input inventory-worksheet-required"
                                :value="is_string($submitterName) ? $submitterName : ''" maxlength="120"
                                :placeholder="$completed ? null : 'Enter full name'"
                                :readonly="$completed" pattern="[^\x00-\x1F\x7F]*"
                                x-bind:aria-invalid="Boolean(fieldError('submitter_name'))"
                                x-bind:aria-describedby="$el.readOnly ? null : (fieldError('submitter_name') ? 'inventory-name-hint inventory-name-error' : 'inventory-name-hint')" />
                            <label for="inventory-name">Name and Signature</label>
                            @unless ($completed)
                                <p id="inventory-name-hint" class="sr-only">Required to export. Sign the exported PDF.</p>
                                <p id="inventory-name-error" class="ui-field-error inventory-worksheet-error" x-cloak
                                    x-show="fieldError('submitter_name')" x-text="fieldError('submitter_name')"></p>
                            @endunless
                        </div>
                        <div>
                            <x-ui.input id="inventory-designation" name="designation" class="inventory-worksheet-input inventory-worksheet-required"
                                :value="is_string($designation) ? $designation : ''"
                                :placeholder="$completed ? null : 'Enter designation'"
                                maxlength="120" :readonly="$completed" pattern="[^\x00-\x1F\x7F]*"
                                x-bind:aria-invalid="Boolean(fieldError('designation'))"
                                x-bind:aria-describedby="fieldError('designation') ? 'inventory-designation-error' : null" />
                            <label for="inventory-designation">Designation</label>
                            @unless ($completed)
                                <p id="inventory-designation-error" class="ui-field-error inventory-worksheet-error" x-cloak
                                    x-show="fieldError('designation')" x-text="fieldError('designation')"></p>
                            @endunless
                        </div>
                    </div>
                </fieldset>
            </form>

        </x-ui.panel>

        @unless ($completed)
            <x-ui.dialog id="inventory-import" title="Import Data">
                <form method="POST" action="{{ route('inventory.tasks.import', $accreditation) }}"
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

            <x-ui.dialog id="inventory-upload-signed" title="Upload Signed Form">
                <form method="POST" action="{{ route('inventory.tasks.upload', $accreditation) }}"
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

            @include('permits-licenses.corporate-documents.preview')
        @endunless
    </div>
</x-app-layout>
