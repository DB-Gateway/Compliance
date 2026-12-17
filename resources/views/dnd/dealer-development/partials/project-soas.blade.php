<section class="dd-escalation-card dd-soa-card" aria-labelledby="pp-soas-heading"
    x-data="{ soaActive: false }" :class="{ 'is-selected': soaActive }"
    @click="soaActive = true" @click.outside="soaActive = false"
    @focusin="soaActive = true"
    @input="if ($event.target.type !== 'file') { isDirty = true; projectPlanErrors.soas = '' }">
    <div class="dd-soa-header">
        <h3 id="pp-soas-heading" class="dd-soa-title">Statement of Accounts</h3>
        @unless ($readOnlyDnd || ($completedView ?? false))
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="dd-inline-action-link dd-remove-row-action" x-cloak x-show="!sectionLocked && projectPlan.soas.length > 1"
                    :aria-label="'Remove SOA ' + projectPlan.soas.length" title="Remove last SOA" @click="removeLastSoa()">
                    <x-icons.x width="14" height="14" /> Remove
                </button>
                <span class="relative inline-flex">
                <button type="button" class="dd-inline-action-link" x-bind:disabled="sectionLocked || (!canAddSoa && !atRetentionLimit)"
                    :aria-describedby="canStartSoa ? 'pp_soa_limit' : 'pp_soa_start_hint'" @click="addSoa()"
                    @blur="if (soaLimitAttempt?.add) soaLimitAttempt = null">
                    <x-icons.plus width="14" height="14" /> Add SOA
                </button>
                <button type="button" class="absolute inset-0 w-full" x-cloak x-show="!sectionLocked && !canStartSoa"
                    aria-label="Show requirements for adding an SOA" aria-describedby="pp_soa_billing_error"
                    @click="soaPrerequisiteAttempted = true"></button>
                </span>
            </div>
        @endunless
    </div>
    <dl class="dd-soa-cost tabular-nums">
        <dt>Total Project Cost</dt>
        <dd x-text="contractCostCents === null ? '—' : formatSoaCurrency(contractCostCents / 100)">—</dd>
    </dl>
    <div id="pp_soa_limit" class="dd-soa-start-hint ui-field-hint flex flex-wrap items-center justify-between gap-2 tabular-nums"
        x-show="canStartSoa" x-cloak>
        <span x-show="soaHeldCents > 0">
            Billing limit <strong x-text="formatSoaCurrency(soaLimitCents / 100)"></strong>
            <span x-text="'(' + Number((100 - Number(projectPlan.retention_percentage)).toFixed(2)) + '%)'"></span>
        </span>
        <span class="ml-auto">Available to bill <strong x-text="formatSoaCurrency(soaAvailableCents / 100)"></strong></span>
    </div>
    @unless ($readOnlyDnd)
        <p id="pp_soa_start_hint" class="ui-field-hint dd-soa-start-hint" tabindex="-1" x-show="!canStartSoa" x-cloak>
            Enter the Total Project Cost in Project Award to start an SOA.
        </p>
    @endunless
    <div class="dd-escalation-table-wrap">
        <table :class="{ 'is-readonly': sectionLocked }" class="dd-escalation-table dd-bidding-table dd-soa-table" aria-labelledby="pp-soas-heading">
            <thead>
                <tr>
                    @foreach (['SOA', 'Date', 'SOA File', 'CV', 'SOA Amount', 'Gateway Paid', 'Outstanding'] as $label)
                        <th scope="col">{{ $label }}@if (! $readOnlyDnd && in_array($label, ['Date', 'SOA File', 'CV', 'SOA Amount', 'Gateway Paid'], true))
                                <span class="ui-field-required" aria-hidden="true">*</span>
                                <span class="sr-only">(Required for each SOA)</span>
                            @endif</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, index) in projectPlan.soas" :key="row.rowKey">
                    <tr>
                        <td>
                            <span class="whitespace-normal" x-text="row.is_retention ? 'Final SOA' : 'SOA ' + (index + 1)"></span>
                        </td>
                        <td data-label="Date" class="relative">
                            <div class="dd-soa-feedback" :class="{ 'has-soa-error': soaFieldFeedback[row.rowKey]?.date?.visible }">
                                <x-ui.dnd-date-input model="row.date" short-month x-bind:id="'pp_soa_date_' + index"
                                    x-bind:min="soaMinDate(index)"
                                    x-bind:aria-label="'Date for SOA ' + (index + 1)"
                                    x-bind:aria-describedby="soaFieldFeedback[row.rowKey]?.date?.visible ? 'pp_soa_date_error_' + index : null"
                                    x-on:input="if ($event.target.value) hideSoaFieldFeedback(row, 'date')"
                                    :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked || !canEditSoa(row)" />
                                <p class="dd-soa-feedback-text" role="status" :id="'pp_soa_date_error_' + index"
                                    x-text="soaFieldFeedback[row.rowKey]?.date?.message || ''"></p>
                            </div>
                            @unless ($readOnlyDnd)
                                <button type="button" class="absolute inset-0 w-full" x-cloak x-show="!sectionLocked && !canStartSoa"
                                    aria-label="Show requirements for SOA date" aria-describedby="pp_soa_billing_error"
                                    @click="soaPrerequisiteAttempted = true"></button>
                            @endunless
                        </td>
                        @foreach (['statement' => 'SOA File', 'voucher' => 'CV'] as $field => $label)
                            <td data-label="{{ $label }}" class="relative">
                                <div class="dd-soa-feedback dd-soa-upload-feedback"
                                    @unless ($readOnlyDnd) :class="{ 'has-soa-error': canEditSoa(row) && soaUploadFeedback(row, '{{ $field }}') }" @endunless>
                                    <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'sectionLocked || !canEditSoa(row)'"
                                        :id="'pp_soa_'.$field.'_'" :title="'Upload '.$label" :model="'row.'.$field"
                                        indexed replaceable inline-icon-actions small-icon-actions class="dd-bid-upload"
                                        upload-label="Upload File" preview-label="View"
                                        accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG"
                                        subtitle="Required for each SOA. PDF, PNG or JPEG."
                                        :compact="true" :full="false" :readonly="$readOnlyDnd"
                                        :register-on-change="false"
                                        on-change="onSoaUpload(row, '{{ $field }}', $event)" />
                                    @unless ($readOnlyDnd)
                                        <p class="dd-soa-feedback-text" role="status" x-text="soaUploadFeedback(row, '{{ $field }}')"></p>
                                    @endunless
                                </div>
                                @unless ($readOnlyDnd)
                                    <button type="button" class="absolute inset-0 w-full" x-cloak x-show="!sectionLocked && !canStartSoa"
                                        aria-label="Show requirements for {{ $label }}" aria-describedby="pp_soa_billing_error"
                                        @click="soaPrerequisiteAttempted = true"></button>
                                @endunless
                            </td>
                        @endforeach
                        @foreach (['amount' => 'SOA Amount', 'paid' => 'Gateway Paid'] as $field => $label)
                            <td data-label="{{ $label }}" class="relative">
                                @php($amountValue = $field === 'amount' ? 'row.is_retention ? finalSoaDisplay(row.amount) : row.amount' : 'row.paid')
                                <div class="dd-soa-feedback" :class="{ 'has-soa-error': soaFieldFeedback[row.rowKey]?.{{ $field }}?.visible }">
                                    <span x-cloak x-show="sectionLocked" class="block text-right whitespace-nowrap tabular-nums"
                                        x-text="row.{{ $field }} === '' ? '—' : formatSoaCurrency(row.{{ $field }})"></span>
                                    <input x-show="!sectionLocked" class="ui-input" :id="'pp_soa_{{ $field }}_' + index"
                                        :aria-label="'{{ $label }} for SOA ' + (index + 1)" :value="{{ $amountValue }}"
                                        :aria-describedby="soaFieldFeedback[row.rowKey]?.{{ $field }}?.visible ? 'pp_soa_{{ $field }}_error_' + index : null"
                                        type="number" step="0.01" inputmode="decimal" placeholder="0.00"
                                        @if ($field === 'amount')
                                            :readonly="Boolean(row.is_retention)"
                                            :min="row.paid || 0" :max="soaRowMaxCents(row) / 100"
                                            :aria-invalid="soaLimitAlert && soaLimitAttempt?.key === row.rowKey ? 'true' : null"
                                            @input.stop="checkSoaLimit(row, $event.target.value)"
                                            aria-errormessage="pp_soa_billing_error"
                                            @change="onSoaMoneyInput(row, 'amount', $event)"
                                        @else
                                            min="0" :max="row.amount || 0"
                                            :aria-invalid="soaPaymentExceedsAmount(row) ? 'true' : null"
                                            @input.stop="onSoaMoneyInput(row, 'paid', $event)"
                                            @unless ($readOnlyDnd) required @endunless
                                        @endif
                                        @disabled($readOnlyDnd) x-bind:disabled="sectionLocked || !canEditSoa(row)">
                                    <p class="dd-soa-feedback-text" role="status" :id="'pp_soa_{{ $field }}_error_' + index"
                                        x-text="soaFieldFeedback[row.rowKey]?.{{ $field }}?.message || ''"></p>
                                </div>
                                @unless ($readOnlyDnd)
                                    <button type="button" class="absolute inset-0 w-full" x-cloak x-show="!sectionLocked && !canStartSoa"
                                        aria-label="Show requirements for {{ $label }}" aria-describedby="pp_soa_billing_error"
                                        @click="soaPrerequisiteAttempted = true"></button>
                                @endunless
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
    @unless ($readOnlyDnd)
        <x-ui.validation-banner id="pp_soa_billing_error" hidden tabindex="-1"

            x-bind:hidden="!(soaLimitAlert || (canStartSoa && soaBillingError) || projectPlanErrors.soas || (soaPrerequisiteAttempted && !canStartSoa))">
            <span x-text="(soaPrerequisiteAttempted && !canStartSoa) ? (awardedContractor ? 'Enter a valid Total Project Cost in Project Award before starting an SOA.' : 'Select an awarded contractor and enter the Total Project Cost in Project Award before starting an SOA.') : (soaLimitAlert || soaBillingError || projectPlanErrors.soas)"></span>
        </x-ui.validation-banner>
    @endunless
    @include('dnd.dealer-development.partials.soa-balances')
</section>
