<section class="dd-escalation-card" aria-labelledby="pp-soas-heading" @input="isDirty = true; projectPlanErrors.soas = ''">
    <div class="dd-escalation-header">
        <h3 id="pp-soas-heading" class="dd-part-title">SOA</h3>
        @unless ($readOnlyDnd)
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="dd-inline-action-link" x-bind:disabled="sectionLocked" @click="addSoa()">
                    <x-icons.plus width="14" height="14" /> Add SOA
                </button>
                <button type="button" class="dd-inline-action-link" x-cloak x-show="!sectionLocked && projectPlan.soas.length > 1"
                    :aria-label="'Remove SOA ' + projectPlan.soas.length" title="Remove last SOA" @click="removeLastSoa()">
                    <x-icons.x width="14" height="14" /> Remove
                </button>
            </div>
        @endunless
    </div>
    @unless ($readOnlyDnd)
        <p class="ui-field-hint px-3 pb-2">Upload a check voucher or proof of payment when you record an amount paid.</p>
    @endunless
    <div class="dd-escalation-table-wrap">
        <table class="dd-escalation-table dd-bidding-table dd-soa-table" aria-labelledby="pp-soas-heading">
            <thead>
                <tr>
                    @foreach (['SOA', 'Date', 'Amount', 'Paid', 'Outstanding', 'Check Voucher / Payment'] as $label)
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
                        @foreach (['date' => 'Date', 'amount' => 'Amount', 'paid' => 'Paid'] as $field => $label)
                            <td data-label="{{ $label }}">
                                @if ($field === 'date')
                                    <x-ui.dnd-date-input model="row.date" x-bind:id="'pp_soa_date_' + index"
                                        x-bind:aria-label="'Date for SOA ' + (index + 1)"
                                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked" />
                                @else
                                    <input class="ui-input" :id="'pp_soa_{{ $field }}_' + index"
                                        :aria-label="'{{ $label }} for SOA ' + (index + 1)" x-model="row.{{ $field }}"
                                        type="number" step="0.01" min="0" placeholder="0.00"
                                        @disabled($readOnlyDnd) x-bind:disabled="sectionLocked">
                                @endif
                            </td>
                        @endforeach
                        <td data-label="Outstanding">
                            <span class="ui-input" x-text="formatPhpCurrency(soaOutstanding(row))"></span>
                        </td>
                        <td data-label="Check Voucher / Payment">
                            <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'" indexed replaceable inline-icon-actions class="dd-bid-upload"
                                id="pp_soa_voucher_" title="Check Voucher / Payment" model="row.voucher"
                                accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG"
                                file-error="soaNeedsVoucher(row) ? 'Upload proof of payment.' : ''"
                                :compact="true" :full="false" :readonly="$readOnlyDnd" />
                        </td>
                    </tr>
                </template>
            </tbody>
            <tfoot class="dd-soa-totals tabular-nums">
                <tr>
                    <td colspan="3"></td>
                    <td>
                        <span>Total paid</span>
                        <strong x-text="formatPhpCurrency(soaTotals.paid)"></strong>
                    </td>
                    <td>
                        <span>Total outstanding</span>
                        <strong x-text="formatPhpCurrency(soaTotals.outstanding)"></strong>
                    </td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="ui-field-error" role="alert" x-show="projectPlanErrors.soas" x-text="projectPlanErrors.soas" x-cloak></p>
</section>
