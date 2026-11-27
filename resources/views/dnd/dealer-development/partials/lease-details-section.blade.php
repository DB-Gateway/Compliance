<x-ui.panel
    id="section-lease-details"
    data-dd-section="lease-details"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('lease-details')"
    title="Lease Details"
    title-id="lease-details-heading"
>
    <x-slot:icon>
        <x-icons.map-pin width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span x-show="getStepStatus('lease-details') === 'completed'" x-cloak>
            <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
        </span>
        <span x-show="getStepStatus('lease-details') === 'incomplete'" x-cloak>
            <x-ui.badge variant="in-progress" size="sm" :dot="true">Needs Attention</x-ui.badge>
        </span>
        <span x-show="getStepStatus('lease-details') === 'active' || getStepStatus('lease-details') === 'pending'">
            <x-ui.badge variant="info" size="sm" :dot="true">Step 3 of {{ count($steps) }}</x-ui.badge>
        </span>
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
        <details class="text-sm" x-show="remainingLeaseMilestones.length" x-cloak>
            <summary class="cursor-pointer font-semibold">Remaining lease requirements</summary>
            <ul class="mt-1 list-disc space-y-1 pl-5">
                <template x-for="milestone in remainingLeaseMilestones" :key="milestone">
                    <li x-text="milestone"></li>
                </template>
            </ul>
        </details>

        {{-- Primary Property Documents --}}
        <section class="dd-part" aria-labelledby="lease-primary-docs-heading">
            <div class="dd-part-head">
                <h3 id="lease-primary-docs-heading" class="dd-part-title">Primary Property Documents</h3>
            </div>

            <div class="dd-lease-doc-grid">
                @foreach ([
                    [
                        'id' => 'lease_contract_file_input',
                        'key' => 'lease_contract_file',
                        'title' => 'Lease Contract',
                        'cta' => 'Upload or view PDF',
                        'accept' => '.pdf,.png,.jpg,.jpeg',
                        'icon' => 'file-text',
                    ],
                    [
                        'id' => 'tax_declaration_file_input',
                        'key' => 'tax_declaration_file',
                        'title' => 'Tax Declaration',
                        'cta' => 'Upload or view PDF',
                        'accept' => '.pdf,.png,.jpg,.jpeg',
                        'icon' => 'scroll-text',
                    ],
                    [
                        'id' => 'rpt_file_input',
                        'key' => 'rpt_file',
                        'title' => 'Real Property Tax',
                        'cta' => 'Upload current receipt',
                        'accept' => '.pdf,.png,.jpg,.jpeg',
                        'icon' => 'banknote',
                    ],
                ] as $docCard)
                    <div
                        class="dd-lease-doc-card"
                        :class="{ 'has-file': Boolean(lease.{{ $docCard['key'] }}) }"
                    >
                        <label for="{{ $docCard['id'] }}" class="dd-lease-doc-trigger">
                            <input
                                id="{{ $docCard['id'] }}"
                                type="file"
                                class="dd-lease-doc-input"
                                accept="{{ $docCard['accept'] }}"
                                aria-labelledby="{{ $docCard['id'] }}-title"
                                aria-describedby="{{ $docCard['id'] }}-meta"
                                @change="onLeaseFileSelected('{{ $docCard['key'] }}', $event)"
                            >

                            <span class="dd-lease-doc-icon" aria-hidden="true">
                                <span x-show="!lease.{{ $docCard['key'] }}">
                                    @if ($docCard['icon'] === 'file-text')
                                        <x-icons.file-text width="18" height="18" />
                                    @elseif ($docCard['icon'] === 'scroll-text')
                                        <x-icons.scroll-text width="18" height="18" />
                                    @else
                                        <x-icons.banknote width="18" height="18" />
                                    @endif
                                </span>
                                <span x-show="Boolean(lease.{{ $docCard['key'] }})" x-cloak>
                                    <x-icons.circle-check width="18" height="18" />
                                </span>
                            </span>

                            <span class="dd-lease-doc-body">
                                <span id="{{ $docCard['id'] }}-title" class="dd-lease-doc-title">{{ $docCard['title'] }}</span>
                                <span
                                    id="{{ $docCard['id'] }}-meta"
                                    class="dd-lease-doc-cta"
                                    x-show="!lease.{{ $docCard['key'] }}"
                                >{{ $docCard['cta'] }}</span>
                                <span
                                    class="dd-lease-doc-filename"
                                    x-show="Boolean(lease.{{ $docCard['key'] }})"
                                    x-text="lease.{{ $docCard['key'] }}"
                                    :title="lease.{{ $docCard['key'] }}"
                                    x-cloak
                                ></span>
                            </span>
                        </label>

                        <button
                            type="button"
                            class="dd-lease-doc-remove"
                            aria-label="Remove {{ $docCard['title'] }}"
                            x-show="Boolean(lease.{{ $docCard['key'] }})"
                            @click="clearLeaseFile('{{ $docCard['key'] }}', '{{ $docCard['id'] }}')"
                            x-cloak
                        >
                            <x-icons.x width="15" height="15" />
                        </button>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Physical Site Location, Lot Area & Site Plan Blueprint --}}
        <section class="dd-part" aria-labelledby="lease-site-details-heading">
            <h3 id="lease-site-details-heading" class="dd-part-title">Site Location</h3>

            <div class="dd-part-box">
                <div class="dd-form-grid">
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

                    <div
                        class="dd-blueprint-card"
                        :class="{ 'has-file': Boolean(lease.site_plan_file) }"
                    >
                        <div class="dd-blueprint-main">
                            <span class="dd-blueprint-icon" aria-hidden="true">
                                <span x-show="!lease.site_plan_file">
                                    <x-icons.map width="20" height="20" />
                                </span>
                                <span x-show="Boolean(lease.site_plan_file)" x-cloak>
                                    <x-icons.circle-check width="20" height="20" />
                                </span>
                            </span>

                            <div class="dd-blueprint-copy">
                                <span
                                    class="dd-blueprint-title"
                                    x-text="lease.site_plan_file || 'Upload Official Site Plan Blueprint'"
                                >Upload Official Site Plan Blueprint</span>
                                <span
                                    id="lease_site_plan_hint"
                                    class="dd-blueprint-sub"
                                    x-text="lease.site_plan_file
                                        ? 'Site plan blueprint attached · PDF, DWG, DXF, PNG or JPEG'
                                        : 'Drop or choose CAD / blueprint file · PDF, DWG, DXF, PNG or JPEG'"
                                >Drop or choose CAD / blueprint file · PDF, DWG, DXF, PNG or JPEG</span>
                            </div>
                        </div>

                        <div class="dd-blueprint-actions">
                            <label for="lease_site_plan_input" class="dd-blueprint-btn">
                                <input
                                    id="lease_site_plan_input"
                                    type="file"
                                    class="dd-blueprint-input"
                                    accept=".pdf,.dwg,.dxf,.png,.jpg,.jpeg"
                                    aria-labelledby="lease_site_plan_label"
                                    aria-describedby="lease_site_plan_hint"
                                    @change="onLeaseFileSelected('site_plan_file', $event)"
                                >
                                <span x-text="lease.site_plan_file ? 'Change Plan' : 'Upload Plan'">Upload Plan</span>
                            </label>

                            <button
                                type="button"
                                class="dd-dropzone-remove"
                                aria-label="Remove Official Site Plan Blueprint"
                                x-show="Boolean(lease.site_plan_file)"
                                @click="clearLeaseFile('site_plan_file', 'lease_site_plan_input')"
                                x-cloak
                            >
                                Remove
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Lease Term & Commercial Terms --}}
        <section class="dd-part" aria-labelledby="lease-commercial-terms-heading">
            <div class="dd-part-head">
                <h3 id="lease-commercial-terms-heading" class="dd-part-title">Lease Term &amp; Commercial Terms</h3>

            </div>

            <div class="dd-part-box">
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
                </div>
            </div>
        </section>
    </div>

    <x-slot:footer>
        <div class="dd-section-footer">
            <x-ui.button
                type="button"
                variant="secondary"
                x-on:click="navigateToStep('documents')"
            >
                Back to Documents
            </x-ui.button>

            <div class="dd-section-footer-right">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    x-on:click="submitSection('draft', 'lease-details')"
                    x-bind:disabled="isSubmitting"
                >
                    <x-slot:icon><x-icons.save width="15" height="15" /></x-slot:icon>
                    <span>Save as Draft</span>
                </x-ui.button>

                <x-ui.button
                    type="button"
                    variant="primary"
                    x-on:click="submitSection('continue', 'lease-details')"
                    x-bind:disabled="isSubmitting"
                >
                    <span>Save Lease Details</span>
                </x-ui.button>
            </div>
        </div>
    </x-slot:footer>
</x-ui.panel>
