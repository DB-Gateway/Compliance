<section class="dd-escalation-card" aria-labelledby="pp-soas-heading" @input="isDirty = true; projectPlanErrors.soas = ''">
    <div class="dd-escalation-header">
        <h3 id="pp-soas-heading" class="dd-part-title">SOA</h3>
        @unless ($readOnlyDnd)
            <button type="button" class="dd-inline-action-link" @click="addSoa()">
                <x-icons.plus width="14" height="14" /> Add SOA
            </button>
        @endunless
    </div>
    <div class="dd-escalation-table-wrap">
        <table class="dd-escalation-table dd-bidding-table" aria-labelledby="pp-soas-heading">
            <thead>
                <tr>
                    @foreach (['SOA', 'Date', 'Amount', 'Paid', 'Outstanding', 'Statement', 'Check Voucher / Payment'] as $label)
                        <th scope="col">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, index) in projectPlan.soas" :key="index">
                    <tr>
                        <td class="whitespace-nowrap"><span x-text="'SOA ' + (index + 1)"></span></td>
                        @foreach (['date' => 'Date', 'amount' => 'Amount', 'paid' => 'Paid'] as $field => $label)
                            <td data-label="{{ $label }}">
                                <input class="ui-input" :id="'pp_soa_{{ $field }}_' + index"
                                    :aria-label="'{{ $label }} for SOA ' + (index + 1)" x-model="row.{{ $field }}"
                                    @if ($field === 'date') type="date" @else type="number" step="0.01" min="0" placeholder="0.00" @endif
                                    @disabled($readOnlyDnd)>
                            </td>
                        @endforeach
                        <td data-label="Outstanding" class="whitespace-nowrap tabular-nums">
                            <span x-text="formatPhpCurrency(soaOutstanding(row))"></span>
                        </td>
                        @foreach (['statement' => 'Statement', 'voucher' => 'Check Voucher / Payment'] as $slot => $label)
                            <td data-label="{{ $label }}">
                                <x-ui.file-dropzone indexed replaceable inline-icon-actions class="dd-bid-upload"
                                    id="pp_soa_{{ $slot }}_" :title="$label" subtitle="Upload" model="row.{{ $slot }}"
                                    accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG"
                                    :compact="true" :full="false" :readonly="$readOnlyDnd" />
                            </td>
                        @endforeach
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
                    <td class="dd-soa-total-outstanding">
                        <span>Total outstanding</span>
                        <strong x-text="formatPhpCurrency(soaTotals.outstanding)"></strong>
                    </td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="ui-field-error" role="alert" x-show="projectPlanErrors.soas" x-text="projectPlanErrors.soas" x-cloak></p>
</section>
