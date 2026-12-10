<section class="dd-escalation-card dd-soa-card" aria-labelledby="pp-soas-heading" @input="isDirty = true; projectPlanErrors.soas = ''">
    <div class="dd-soa-header">
        <h3 id="pp-soas-heading" class="dd-soa-title">Statement of Accounts</h3>
        @unless ($readOnlyDnd)
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="dd-inline-action-link dd-soa-remove" x-cloak x-show="!sectionLocked && projectPlan.soas.length > 1"
                    :aria-label="'Remove SOA ' + projectPlan.soas.length" title="Remove last SOA" @click="removeLastSoa()">
                    <x-icons.x width="14" height="14" /> Remove
                </button>
                <button type="button" class="dd-inline-action-link" x-bind:disabled="sectionLocked" @click="addSoa()">
                    <x-icons.plus width="14" height="14" /> Add SOA
                </button>
            </div>
        @endunless
    </div>
    <dl class="dd-soa-cost tabular-nums">
        <dt>Total Project Cost</dt>
        <dd x-text="contractCostCents === null ? '—' : formatSoaCurrency(contractCostCents / 100)">—</dd>
    </dl>
    <div class="dd-escalation-table-wrap">
        <table class="dd-escalation-table dd-bidding-table dd-soa-table" aria-labelledby="pp-soas-heading">
            <thead>
                <tr>
                    @foreach (['SOA', 'Date', 'SOA File', 'CV', 'SOA Amount', 'Gateway Paid', 'Outstanding'] as $label)
                        <th scope="col">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, index) in projectPlan.soas" :key="row.rowKey">
                    <tr>
                        <td>
                            <span class="whitespace-nowrap" x-text="'SOA ' + (index + 1)"></span>
                        </td>
                        <td data-label="Date">
                            <x-ui.dnd-date-input model="row.date" short-month x-bind:id="'pp_soa_date_' + index"
                                x-bind:aria-label="'Date for SOA ' + (index + 1)"
                                :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked" />
                        </td>
                        <td data-label="SOA File">
                            <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'" indexed replaceable inline-icon-actions class="dd-bid-upload"
                                id="pp_soa_statement_" title="Upload SOA File" upload-label="Upload" preview-label="View" model="row.statement"
                                accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG"
                                :compact="true" :full="false" :readonly="$readOnlyDnd" />
                        </td>
                        <td data-label="CV">
                            <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'" indexed replaceable inline-icon-actions class="dd-bid-upload"
                                id="pp_soa_voucher_" title="Upload CV" upload-label="Upload" preview-label="View" model="row.voucher"
                                accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG"
                                file-error="soaNeedsVoucher(row) ? 'Upload proof of payment.' : ''"
                                :compact="true" :full="false" :readonly="$readOnlyDnd" />
                        </td>
                        @foreach (['amount' => 'SOA Amount', 'paid' => 'Gateway Paid'] as $field => $label)
                            <td data-label="{{ $label }}">
                                <input class="ui-input" :id="'pp_soa_{{ $field }}_' + index"
                                    :aria-label="'{{ $label }} for SOA ' + (index + 1)" x-model="row.{{ $field }}"
                                    type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" placeholder="0.00"
                                    @disabled($readOnlyDnd) x-bind:disabled="sectionLocked">
                            </td>
                        @endforeach
                        <td data-label="Outstanding" x-text="formatSoaCurrency(soaOutstanding(row))"></td>
                    </tr>
                </template>
            </tbody>
            <tfoot class="dd-soa-totals tabular-nums">
                <tr>
                    <th scope="row" colspan="4">Total</th>
                    @foreach (['billed', 'paid', 'outstanding'] as $key)
                        <td x-text="formatSoaCurrency(soaTotals.{{ $key }})"></td>
                    @endforeach
                </tr>
            </tfoot>
        </table>
    </div>
    @include('dnd.dealer-development.partials.soa-balances')
    <p class="ui-field-error" role="alert" x-show="projectPlanErrors.soas" x-text="projectPlanErrors.soas" x-cloak></p>
</section>
