<x-ui.panel class="inventory-worksheet-panel" flush footer-class="ui-sticky-section-actions" aria-labelledby="inventory-form-title">

    <form id="inventory-worksheet" class="inventory-worksheet"
        method="POST" action="{{ route('inventory.tasks.save', $taskParameters) }}"
        x-ref="worksheet"
        x-effect="placeholderRow = rows.findLastIndex(row => hasUnitValues(row)) + 1"
        @input="worksheetInput($event.target)"
        @invalid.capture="showValidationToast($event)"
        @submit="validateWorksheet($event)"
        @if ($errors->any()) x-init="$nextTick(() => focusInvalidField())" @endif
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
                <col class="inventory-worksheet-serial">
                <col class="inventory-worksheet-chassis">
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
                                <x-ui.field-error class="inventory-worksheet-error" :role="null" x-cloak
                                    x-bind:id="'inventory-unit-' + index + '-{{ $key }}-error'"
                                    x-show="fieldError('units.' + index + '.{{ $key }}')"
                                    x-text="fieldError('units.' + index + '.{{ $key }}')" />
                            </td>
                        @endforeach
                    </tr>
                </template>
            </tbody>
        </table>

        <div class="inventory-worksheet-row-note">
            <p>* Add row/s if necessary</p>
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
        </div>

        <fieldset class="inventory-worksheet-submitter">
            <legend>Submitted by:</legend>
            <div class="inventory-worksheet-signatures">
                <div>
                    <x-ui.input id="inventory-name" name="submitter_name" class="inventory-worksheet-input inventory-worksheet-required"
                        :value="is_string($submitterName) ? $submitterName : ''" maxlength="120"
                        placeholder="Enter full name"
                        pattern="[^\x00-\x1F\x7F]*"
                        x-bind:aria-invalid="Boolean(fieldError('submitter_name'))"
                        x-bind:aria-describedby="fieldError('submitter_name') ? 'inventory-name-hint inventory-name-error' : 'inventory-name-hint'" />
                    <label for="inventory-name">Name and Signature</label>
                    <p id="inventory-name-hint" class="sr-only">Required to export. Sign the exported PDF.</p>
                    <x-ui.field-error id="inventory-name-error" class="inventory-worksheet-error" :role="null" x-cloak
                        x-show="fieldError('submitter_name')" x-text="fieldError('submitter_name')" />
                </div>
                <div>
                    <x-ui.input id="inventory-designation" name="designation" class="inventory-worksheet-input inventory-worksheet-required"
                        :value="is_string($designation) ? $designation : ''"
                        placeholder="Enter designation"
                        maxlength="120" pattern="[^\x00-\x1F\x7F]*"
                        x-bind:aria-invalid="Boolean(fieldError('designation'))"
                        x-bind:aria-describedby="fieldError('designation') ? 'inventory-designation-error' : null" />
                    <label for="inventory-designation">Designation</label>
                    <x-ui.field-error id="inventory-designation-error" class="inventory-worksheet-error" :role="null" x-cloak
                        x-show="fieldError('designation')" x-text="fieldError('designation')" />
                </div>
            </div>
        </fieldset>
    </form>

    <x-slot:footer>
        <x-ui.button type="submit" form="inventory-worksheet" size="sm">Save Changes</x-ui.button>
    </x-slot:footer>
</x-ui.panel>
