@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
@endphp

<x-ui.panel :variant="$sectionPanelVariant ?? 'default'"
    id="section-lease-details"
    data-dd-section="lease-details"
    @focusin.capture="activateUnfinishedSection('lease-details')" @pointerdown.capture="activateUnfinishedSection('lease-details')"
                    x-data="{ get sectionLocked() { return this.isSectionLocked('lease-details') } }"
    :disclosure="$readOnlyDnd ? 'lease-details' : null"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('lease-details')"
    title="Lease Details"
    title-id="lease-details-heading"
>
    <x-slot:icon>
        <x-icons.map-pin width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <div @class(['pl-permit-panel-badges' => ! $readOnlyDnd])>
            @include('dnd.dealer-development.partials.section-status', ['complete' => 'isLeaseDetailsComplete', 'started' => 'hasLeaseActivity'])
        </div>
    </x-slot:actions>

    <div
        class="ui-validation-banner"
        style="margin-top: 0; margin-bottom: 16px;"
        role="alert"
        x-show="leaseValidationSummary !== ''"
        x-cloak
    >
        <span class="ui-validation-banner-icon" aria-hidden="true">
            <x-icons.triangle-alert width="16" height="16" />
        </span>
        <span x-text="leaseValidationSummary"></span>
    </div>

    <div class="dd-parts-stack dd-lease-layout">
        {{-- Primary Property Documents --}}
        <section class="dd-part" aria-label="Primary Property Documents">
            <div class="dd-lease-doc-grid">
                @foreach ([
                    [
                        'id' => 'lease_contract_file_input',
                        'key' => 'lease_contract_file',
                        'title' => 'Lease Contract',
                        'accept' => '.pdf,.png,.jpg,.jpeg',
                        'formats' => 'PDF, PNG or JPEG',
                        'icon' => 'file-text',
                    ],
                    [
                        'id' => 'tax_declaration_file_input',
                        'key' => 'tax_declaration_file',
                        'title' => 'Tax Declaration',
                        'accept' => '.pdf,.png,.jpg,.jpeg',
                        'formats' => 'PDF, PNG or JPEG',
                        'icon' => 'scroll-text',
                    ],
                    [
                        'id' => 'rpt_file_input',
                        'key' => 'rpt_file',
                        'title' => 'Real Property Tax',
                        'accept' => '.pdf,.png,.jpg,.jpeg',
                        'formats' => 'PDF, PNG or JPEG',
                        'icon' => 'banknote',
                    ],
                ] as $docCard)
                    <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                        replaceable
                        :id="$docCard['id']"
                        :title="$docCard['title']"
                        :model="'lease.' . $docCard['key']"
                        :accept="$docCard['accept']"
                        :formats="$docCard['formats']"
                        :full="false"
                        :compact="true"
                        :readonly="$readOnlyDnd"
                        :on-change="'onLeaseFileSelected(\'' . $docCard['key'] . '\', $event)'"
                        :on-remove="'clearLeaseFile(\'' . $docCard['key'] . '\', \'' . $docCard['id'] . '\')'"
                    >
                        <x-slot:icon>
                            @if ($docCard['icon'] === 'file-text')
                                <x-icons.file-text width="20" height="20" />
                            @elseif ($docCard['icon'] === 'scroll-text')
                                <x-icons.scroll-text width="20" height="20" />
                            @else
                                <x-icons.banknote width="20" height="20" />
                            @endif
                        </x-slot:icon>
                    </x-ui.file-dropzone>
                @endforeach
            </div>
        </section>

        {{-- Physical Site Location, Lot Area & Site Plan Blueprint --}}
        <section class="dd-part" aria-labelledby="lease-site-details-heading">
            <h3 id="lease-site-details-heading" class="dd-part-title">Site Location</h3>

            <div class="dd-form-grid dd-site-location-fields">
                <div class="ui-field">
                    <label for="lease_site_address" class="ui-field-label">
                        <span>Physical Site Address</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.input
                        id="lease_site_address"
                        name="lease[site_address]"
                        type="text"
                        placeholder="e.g., Km. 72 Pres. Jose P. Laurel Hwy, Brgy. Marawoy"
                        :value="$formState['lease']['site_address']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        x-model="lease.site_address"
                        x-on:input="onLeaseFieldChange('site_address', lease.site_address)"
                        x-bind:aria-invalid="leaseErrors.site_address ? 'true' : null"
                        aria-describedby="lease_site_address-error"
                        required
                    />
                    <p
                        id="lease_site_address-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="leaseErrors.site_address !== ''"
                        x-text="leaseErrors.site_address"
                        x-cloak
                    ></p>
                </div>

                <div class="ui-field">
                    <label for="lease_lot_area" class="ui-field-label">
                        <span>Total Lot Area (sqm)</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.input
                        id="lease_lot_area"
                        name="lease[lot_area]"
                        type="number"
                        min="0"
                        step="0.01"
                        inputmode="decimal"
                        placeholder="e.g., 4500"
                        :value="$formState['lease']['lot_area']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        x-model="lease.lot_area"
                        x-on:input="onLeaseFieldChange('lot_area', lease.lot_area)"
                        x-bind:aria-invalid="leaseErrors.lot_area ? 'true' : null"
                        aria-describedby="lease_lot_area-error"
                        required
                    />
                    <p
                        id="lease_lot_area-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="leaseErrors.lot_area !== ''"
                        x-text="leaseErrors.lot_area"
                        x-cloak
                    ></p>
                </div>

                <div class="ui-field">
                    <label for="lease_city" class="ui-field-label">
                        <span>City / Municipality</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.input
                        id="lease_city"
                        name="lease[city]"
                        type="text"
                        placeholder="e.g., Lipa City"
                        :value="$formState['lease']['city']"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        x-model="lease.city"
                        x-on:input="onLeaseFieldChange('city', lease.city)"
                        x-bind:aria-invalid="leaseErrors.city ? 'true' : null"
                        aria-describedby="lease_city-error"
                        required
                    />
                    <p
                        id="lease_city-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="leaseErrors.city !== ''"
                        x-text="leaseErrors.city"
                        x-cloak
                    ></p>
                </div>

                <div class="ui-field">
                    <label for="lease_region" class="ui-field-label">
                        <span>Region</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.select
                        id="lease_region"
                        name="lease[region]"
                        :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                        x-model="lease.region"
                        x-on:change="onLeaseFieldChange('region', lease.region)"
                        x-bind:aria-invalid="leaseErrors.region ? 'true' : null"
                        aria-describedby="lease_region-error"
                        required
                    >
                        <option value="">Select region</option>
                        @foreach ($regionOptions as $value => $label)
                            <option value="{{ $value }}" @selected($formState['lease']['region'] === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <p
                        id="lease_region-error"
                        class="ui-field-error"
                        role="alert"
                        x-show="leaseErrors.region !== ''"
                        x-text="leaseErrors.region"
                        x-cloak
                    ></p>
                </div>
            </div>

            {{-- Official Site Plan Blueprint --}}
            <div class="ui-field">
                <span id="lease_site_plan_label" class="ui-field-label">Official Site Plan Blueprint</span>

                <x-ui.file-dropzone :locked-when="$readOnlyDnd ? null : 'sectionLocked'"
                    replaceable
                    id="lease_site_plan_input"
                    title="{{ $readOnlyDnd ? 'Official Site Plan Blueprint' : 'Upload Official Site Plan Blueprint' }}"
                    model="lease.site_plan_file"
                    accept=".pdf,.dwg,.dxf,.png,.jpg,.jpeg"
                    formats="PDF, DWG, DXF, PNG or JPEG"
                    :readonly="$readOnlyDnd"
                    on-change="onLeaseFileSelected('site_plan_file', $event)"
                    on-remove="clearLeaseFile('site_plan_file', 'lease_site_plan_input')"
                >
                    <x-slot:icon>
                        <x-icons.map width="20" height="20" />
                    </x-slot:icon>
                </x-ui.file-dropzone>
            </div>
        </section>

        {{-- Lease Term --}}
        <section id="lease-renewal-decision" class="dd-part dd-section-anchor" aria-labelledby="lease-commercial-terms-heading" tabindex="-1">
            <div class="dd-part-head">
                <h3 id="lease-commercial-terms-heading" class="dd-part-title">Lease Term</h3>

            </div>

            <div class="dd-part-box">
                @if (! $readOnlyDnd)
                    <x-ui.alert variant="warning" class="dd-lease-decision-alert"
                        x-show="leaseRenewalNoticeMeta && todayDate >= leaseRenewalNoticeMeta.dueDateIso" x-cloak>
                        <div class="dd-lease-decision-row">
                            <x-icons.triangle-alert width="18" height="18" aria-hidden="true" />
                            <div>
                                <strong x-text="lease.renewal_intent ? 'Lease decision recorded' : 'Lease decision needed'"></strong>
                                <div x-text="leaseDecisionSummary"></div>
                            </div>
                            <x-ui.button type="button" size="sm" variant="secondary" aria-haspopup="dialog"
                                aria-controls="leaseDecisionDialog" x-bind:disabled="sectionLocked" x-on:click="openLeaseDecision()">Review decision</x-ui.button>
                        </div>
                    </x-ui.alert>
                @endif
                <div class="dd-form-grid dd-lease-terms-grid">
                    <div class="ui-field">
                        <label for="lease_start_date" class="ui-field-label">
                            <span>Lease Start Date</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <x-ui.input
                            id="lease_start_date"
                            name="lease[start_date]"
                            type="date"
                            :value="$formState['lease']['start_date']"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="lease.start_date"
                            x-on:input="onLeaseFieldChange('start_date', lease.start_date)"
                            x-bind:aria-invalid="leaseErrors.start_date ? 'true' : null"
                            aria-describedby="lease_start_date-error"
                            required
                        />
                        <p
                            id="lease_start_date-error"
                            class="ui-field-error"
                            role="alert"
                            x-show="leaseErrors.start_date !== ''"
                            x-text="leaseErrors.start_date"
                            x-cloak
                        ></p>
                    </div>

                    <div class="ui-field">
                        <label for="lease_end_date" class="ui-field-label">
                            <span>Lease End Date</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <x-ui.input
                            id="lease_end_date"
                            name="lease[end_date]"
                            type="date"
                            :value="$formState['lease']['end_date']"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="lease.end_date"
                            x-on:input="onLeaseFieldChange('end_date', lease.end_date)"
                            x-bind:aria-invalid="leaseErrors.end_date ? 'true' : null"
                            aria-describedby="lease_end_date-error"
                            required
                        />
                        <p
                            id="lease_end_date-error"
                            class="ui-field-error"
                            role="alert"
                            x-show="leaseErrors.end_date !== ''"
                            x-text="leaseErrors.end_date"
                            x-cloak
                        ></p>
                    </div>

                    <div class="ui-field">
                        <label for="lease_monthly_rent" class="ui-field-label">
                            <span>Starting Monthly Rent (PHP)</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <x-ui.input
                            id="lease_monthly_rent"
                            name="lease[monthly_rent]"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            placeholder="e.g., 450000.00"
                            :value="$formState['lease']['monthly_rent']"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="lease.monthly_rent"
                            x-on:input="onLeaseFieldChange('monthly_rent', lease.monthly_rent)"
                            x-bind:aria-invalid="leaseErrors.monthly_rent ? 'true' : null"
                            aria-describedby="lease_monthly_rent-error"
                            required
                        />
                        <p
                            id="lease_monthly_rent-error"
                            class="ui-field-error"
                            role="alert"
                            x-show="leaseErrors.monthly_rent !== ''"
                            x-text="leaseErrors.monthly_rent"
                            x-cloak
                        ></p>
                    </div>

                    <div class="ui-field">
                        <label for="lease_annual_escalation" class="ui-field-label">
                            <span>Annual Escalation (%)</span>
                        </label>
                        <x-ui.input
                            id="lease_annual_escalation"
                            name="lease[annual_escalation]"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            inputmode="decimal"
                            placeholder="e.g., 5.0"
                            :value="$formState['lease']['annual_escalation']"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="lease.annual_escalation"
                            x-on:input="onLeaseFieldChange('annual_escalation', lease.annual_escalation)"
                            x-bind:aria-invalid="leaseErrors.annual_escalation ? 'true' : null"
                            aria-describedby="lease_annual_escalation-error"
                        />
                        <p
                            id="lease_annual_escalation-error"
                            class="ui-field-error"
                            role="alert"
                            x-show="leaseErrors.annual_escalation !== ''"
                            x-text="leaseErrors.annual_escalation"
                            x-cloak
                        ></p>
                    </div>

                    <div class="ui-field">
                        <label for="lease_escalation_start_date" class="ui-field-label">
                            <span>Escalation Start Date</span>
                        </label>
                        <x-ui.input
                            id="lease_escalation_start_date"
                            name="lease[escalation_start_date]"
                            type="date"
                            :value="$formState['lease']['escalation_start_date'] ?? ''"
                            :disabled="$readOnlyDnd" x-bind:disabled="sectionLocked"
                            x-model="lease.escalation_start_date"
                            x-bind:min="lease.start_date || null"
                            x-bind:max="lease.end_date || null"
                            x-on:input="onLeaseFieldChange('escalation_start_date', lease.escalation_start_date)"
                            x-bind:aria-invalid="leaseErrors.escalation_start_date ? 'true' : null"
                            aria-describedby="lease_escalation_start_date-error"
                        />
                        <p
                            id="lease_escalation_start_date-error"
                            class="ui-field-error"
                            role="alert"
                            x-show="leaseErrors.escalation_start_date !== ''"
                            x-text="leaseErrors.escalation_start_date"
                            x-cloak
                        ></p>
                    </div>
                </div>

                <div class="dd-lease-results">
                    <p class="dd-lease-results-label">Calculated automatically</p>
                    <div class="dd-lease-summary-grid" aria-live="polite">
                        <div class="dd-lease-stat is-term">
                            <div class="dd-lease-stat-copy">
                                <span class="dd-lease-stat-label">Total Agreed Term</span>
                                <strong class="dd-lease-stat-value" x-text="leaseAgreedTermLabel">—</strong>
                            </div>
                            <span class="dd-lease-stat-icon" aria-hidden="true">
                                <x-icons.calendar width="22" height="22" />
                            </span>
                        </div>

                        <div
                            class="dd-lease-stat"
                            :class="leaseRemainingPeriodTone"
                        >
                            <div class="dd-lease-stat-copy">
                                <span class="dd-lease-stat-label">Remaining Period</span>
                                <strong class="dd-lease-stat-value" x-text="leaseRemainingPeriodLabel">—</strong>
                            </div>
                            <span class="dd-lease-stat-icon" aria-hidden="true">
                                <x-icons.hourglass width="22" height="22" />
                            </span>
                        </div>
                    </div>

                    {{-- Rent Escalation Forecast Table --}}
                    <div
                        class="dd-escalation-card"
                        x-show="leaseEscalationForecast.ready"
                        x-transition.opacity.duration.160ms
                        x-cloak
                        aria-live="polite"
                    >
                        <div class="dd-escalation-header">
                            <div class="dd-escalation-heading">
                                <span class="dd-escalation-header-icon" aria-hidden="true">
                                    <x-icons.calculator width="17" height="17" />
                                </span>
                                <h4
                                    class="dd-escalation-title"
                                    x-text="`Rent Escalation Forecast (${leaseEscalationForecast.rateLabel} Yearly)`"
                                >Rent Escalation Forecast</h4>
                            </div>

                            <button
                                type="button"
                                class="dd-escalation-toggle"
                                aria-expanded="true"
                                :aria-expanded="leaseEscalationTableOpen ? 'true' : 'false'"
                                aria-controls="lease-escalation-table-wrap"
                                @click="leaseEscalationTableOpen = !leaseEscalationTableOpen"
                            >
                                <span x-text="leaseEscalationTableOpen ? 'Hide Table' : 'Show Table'">Hide Table</span>
                                <x-icons.chevron-down class="ui-disclosure-chevron" width="15" height="15" />
                            </button>
                        </div>

                        <x-ui.disclosure-body
                            id="lease-escalation-table-wrap"
                            body-class="dd-escalation-table-wrap"
                            expanded="leaseEscalationTableOpen"
                            :initially-open="true"
                        >
                            <table class="dd-escalation-table">
                                <caption class="sr-only">Projected yearly rent escalation schedule</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Period</th>
                                        <th scope="col">Monthly Rent (PHP)</th>
                                        <th scope="col">Annual Total (PHP)</th>
                                        <th scope="col" class="dd-escalation-col-status">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in leaseEscalationForecast.rows" :key="row.yearNumber">
                                        <tr :class="{ 'is-current-row': row.status === 'current' }">
                                            <td data-label="Period" class="dd-escalation-cell-period">
                                                <span x-text="row.periodLabel"></span>
                                            </td>
                                            <td data-label="Monthly Rent (PHP)" class="dd-escalation-cell-amount">
                                                <span x-text="row.monthlyRentLabel"></span>
                                                <span
                                                    class="dd-escalation-split-note"
                                                    x-show="row.isSplitRate && row.monthlyDetail"
                                                    x-text="row.monthlyDetail"
                                                ></span>
                                            </td>
                                            <td data-label="Annual Total (PHP)" class="dd-escalation-cell-amount">
                                                <span x-text="row.annualTotalLabel"></span>
                                            </td>
                                            <td data-label="Status" class="dd-escalation-col-status">
                                                <span
                                                    x-show="row.status === 'current'"
                                                    class="ui-badge ui-badge-sm ui-badge-resolved"
                                                >Current</span>
                                                <span
                                                    x-show="row.status === 'completed'"
                                                    class="ui-badge ui-badge-sm ui-badge-pending"
                                                >Completed</span>
                                                <span
                                                    x-show="row.status === 'scheduled'"
                                                    class="dd-escalation-status-scheduled"
                                                >Scheduled</span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </x-ui.disclosure-body>
                    </div>

                    <x-ui.button type="button" variant="secondary" aria-haspopup="dialog" x-on:click="openLeaseTermsDialog()">
                        View Terms
                    </x-ui.button>
                </div>
            </div>
        </section>
    </div>

    @if (! $readOnlyDnd)
        <x-ui.dialog id="leaseDecisionDialog" title="Lease decision" size="sm" x-ref="leaseDecisionDialog"
            x-on:cancel="if (isSubmitting) $event.preventDefault()">
            <div class="dd-lease-decision-fields">
                <p>Current lease ends <strong x-text="leaseRenewalNoticeMeta?.endDisplayDate"></strong>.</p>
                <div class="ui-field">
                    <label for="lease_renewal_intent" class="ui-field-label">Decision</label>
                    <x-ui.select id="lease_renewal_intent" x-model="decisionDraft.intent" x-bind:disabled="isSubmitting"
                        x-on:change="decisionDraft.duration = ''; decisionDraft.error = ''">
                        <option value="">Choose a decision</option>
                        <option value="renew">Renew lease</option>
                        <option value="extend">Extend current lease</option>
                        <option value="end">End at expiry</option>
                    </x-ui.select>
                </div>
                <div class="ui-field" x-show="['renew', 'extend'].includes(decisionDraft.intent)" x-cloak>
                    <label for="lease_renewal_duration" class="ui-field-label"
                        x-text="decisionDraft.intent === 'extend' ? 'Extension duration (months)' : 'New lease duration (months)'"></label>
                    <x-ui.input id="lease_renewal_duration" type="number" min="1" max="2147483647" step="1"
                        x-on:keydown.enter.prevent="saveLeaseDecision()" x-model="decisionDraft.duration" x-bind:disabled="isSubmitting" x-on:input="decisionDraft.error = ''"
                        aria-describedby="lease-decision-error" />
                </div>
                <p x-show="decisionDraft.intent === 'end'" x-cloak>The lease will end on its current expiry date. Reminders will stop.</p>
                <p id="lease-decision-error" role="alert" class="ui-field-error" x-show="decisionDraft.error" x-text="decisionDraft.error"></p>
            </div>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSubmitting">Cancel</x-ui.button>
                <x-ui.button type="button" x-on:click="saveLeaseDecision()" x-bind:disabled="isSubmitting || !decisionDraft.intent">Save decision</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif

    <x-ui.dialog
        id="leaseTermsSummaryDialog"
        eyebrow="LEASE TERM SUMMARY"
        title="Lease Terms &amp; Escalation Schedule"
        size="md"
        variant="info"
    >
        <x-slot:icon>
            <x-icons.calendar width="19" height="19" />
        </x-slot:icon>

        <dl class="dd-lease-terms-dl">
            <div class="dd-lease-terms-dl-row">
                <dt>Lease Period</dt>
                <dd x-text="leaseRenewalNoticeMeta ? `${leaseRenewalNoticeMeta.startDisplayDate} – ${leaseRenewalNoticeMeta.endDisplayDate}` : '—'"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Total Agreed Term</dt>
                <dd x-text="leaseAgreedTermLabel"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Remaining Period</dt>
                <dd x-text="leaseRemainingPeriodLabel"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Starting Monthly Rent</dt>
                <dd class="dd-lease-num" x-text="formatLeasePhp(lease.monthly_rent)"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Annual Escalation Rate</dt>
                <dd x-text="leaseEscalationForecast.rateLabel ? `${leaseEscalationForecast.rateLabel} Yearly` : '—'"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Escalation Start Date</dt>
                <dd x-text="leaseEscalationForecast.escalationStartLabel || '—'"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Projected Total Contract Rent</dt>
                <dd class="dd-lease-num dd-lease-terms-total" x-text="leaseEscalationForecast.totalContractRentLabel || '—'"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>First lease reminder</dt>
                <dd x-text="leaseRenewalNoticeMeta ? `${leaseRenewalNoticeMeta.dueDisplayDate} (12 months before expiry)` : '—'"></dd>
            </div>
        </dl>

        <x-slot:footer>
            <x-ui.button type="button" variant="primary" data-dialog-close>
                Close
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>

    @unless ($readOnlyDnd)
        @include('dnd.dealer-development.partials.section-actions', ['section' => 'lease-details'])
    @endunless
</x-ui.panel>
