@php
    $readOnlyDnd = (bool) ($readOnlyDnd ?? false);
@endphp

<x-ui.panel :variant="$sectionPanelVariant ?? 'default'"
    id="section-lease-details"
    data-dd-section="lease-details"
    @focusin.capture="activateUnfinishedSection('lease-details', $event)" @pointerdown.capture="activateUnfinishedSection('lease-details', $event)"
                    x-data="{ get sectionLocked() { return this.isSectionLocked('lease-details') }, get leaseFieldsLocked() { return this.sectionLocked || ((this.lease.lease_source === 'existing' || this.lease.is_shared) && !this.sharedLeaseEditing) } }"
    :disclosure="$readOnlyDnd ? 'lease-details' : null"
    class="dd-section-anchor dd-section-panel"
    x-bind:class="sectionPanelClasses('lease-details')"
    title-id="lease-details-heading"
>
    <x-slot:title><span x-text="propertyTenure === 'owned' ? 'Site Details' : 'Lease Documents'">{{ ($formState['property_tenure'] ?? 'leased') === 'owned' ? 'Site Details' : 'Lease Documents' }}</span></x-slot:title>
    <x-slot:icon>
        <x-icons.map-pin width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <div @class(['pl-permit-panel-badges' => ! $readOnlyDnd])>
            @include('dnd.dealer-development.partials.section-status', ['complete' => 'isLeaseDetailsSavedComplete', 'started' => 'hasLeaseActivity'])
        </div>
    </x-slot:actions>

    @unless ($readOnlyDnd)
        <p class="ui-alert ui-alert-info" x-show="requiresNoticeOfAward('lease-details')" x-cloak>
            Upload and confirm both the Business Plan and Notice of Award in Dealer Documents to unlock this section.
        </p>
    @endunless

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

    @unless ($readOnlyDnd || ($leaseDirectoryView ?? false))
        <template x-init="deferSection($el, 'lease-details')" x-if="mountedSections['lease-details']">
    @endunless
    <div class="dd-parts-stack dd-lease-layout">
        @if ($readOnlyDnd)
            <div x-show="lease.linked_dealers.length > 1" x-cloak class="ui-inline-alert">
                Linked dealers:
                <template x-for="dealer in lease.linked_dealers" :key="dealer.id">
                    <a x-show="dealer.dealer_application_id" class="ui-table-ref" :href="`/dnd/dealer-development/${dealer.dealer_application_id}/edit?section=lease-details`" x-text="dealer.name"></a>
                </template>
            </div>
        @endif
        @if (! $readOnlyDnd)
            <section class="dd-part dd-lease-source" aria-label="Lease source" x-show="propertyTenure !== 'owned'" x-cloak>
                @unless ($leaseDirectoryView ?? false)
                <div class="dd-lease-source-tabs" role="tablist" aria-label="Lease source">
                    <button type="button" role="tab" :aria-selected="!existingLeaseTabSelected" :class="{ 'is-active': !existingLeaseTabSelected }" :disabled="sectionLocked" @click="requestNewLease()">Create a new lease</button>
                    <button type="button" role="tab" :aria-selected="existingLeaseTabSelected" :class="{ 'is-active': existingLeaseTabSelected }"
                        :disabled="isLeasePickerDisabled"
                        :title="isStandaloneFacility ? 'Standalone facilities cannot share a lease.' : (!canUseExistingLease ? 'Only active dealers with a saved hub can share a lease.' : null)"
                        x-bind:aria-busy="leasePickerLoading" @click="openLeasePicker()">
                        <x-icons.lock-keyhole x-show="isStandaloneFacility" x-cloak width="15" height="15" />
                        Use an existing lease
                    </button>
                </div>
                @endunless
                <div class="dd-shared-lease-notice dd-shared-lease-summary"
                    x-show="lease.shared_lease_dealers.length > 0 && (lease.is_shared || lease.lease_source === 'existing')" x-cloak>
                    <x-icons.users width="18" height="18" />
                    <div class="dd-shared-lease-content">
                        <strong x-text="usesExistingLease ? 'Existing shared lease' : 'Shared lease'"></strong>
                        <ul class="dd-shared-lease-dealers" aria-label="Dealers sharing this lease">
                            <template x-for="dealer in lease.shared_lease_dealers" :key="dealer.id">
                                <li>
                                    <a x-show="dealer.dealer_application_id" class="dd-lease-dealer" :href="`/dnd/dealer-development/${dealer.dealer_application_id}/edit?section=lease-details`" x-text="dealer.name"></a>
                                    <span x-show="!dealer.dealer_application_id" class="dd-lease-dealer" x-text="dealer.name"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </section>
            <x-ui.dialog id="newLeaseConfirmDialog" x-ref="newLeaseConfirmDialog" title="Create a new lease?" size="sm">
                <p x-show="!leaseBeforeSelection && lease.is_shared" x-cloak>Start a blank lease for <strong x-text="dealerName.trim() || 'this dealer'"></strong>. Saving Lease Documents will switch this dealer to the new lease. The shared lease and its documents stay available to the other linked dealers.</p>
                <p x-show="leaseBeforeSelection" x-cloak>Remove the selected lease from this edit and return to the previous lease fields. Save Changes to apply your edits.</p>
                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" @click="$refs.newLeaseConfirmDialog.close()">Cancel</x-ui.button>
                    <x-ui.button type="button" @click="$refs.newLeaseConfirmDialog.close(); restoreNewLease()">Create New Lease</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
            <x-ui.dialog id="sharedLeaseEditDialog" x-ref="sharedLeaseEditDialog" title="Edit shared lease?" size="sm">
                <p>Changes to this lease and its documents will apply to every linked dealer. Continue to edit the shared lease?</p>
                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="button" @click="confirmSharedLeaseEdit()">Confirm Edit</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
            <x-ui.dialog id="leasePickerDialog" x-ref="leasePickerDialog" size="xl" aria-labelledby="leasePickerTitle" @close="leasePickerSelection = null; leasePickerConfirmed = false">
                <x-slot:header>
                    <h2 id="leasePickerTitle" class="ui-dialog-title dd-lease-picker-title">Use an Existing Lease</h2>
                    <p class="dd-lease-picker-subtitle" x-text="dealerName.trim() || 'New dealer'"></p>
                    <p class="dd-lease-picker-subtitle" x-show="savedFacilityHub.trim()" x-cloak>
                        Facility Hub <strong x-text="savedFacilityHub.trim()"></strong>
                    </p>
                </x-slot:header>
                <div class="dd-lease-picker-filters">
                    <div class="ui-field">
                        <label class="ui-field-label" for="lease-source-search">Search eligible leases</label>
                        <x-ui.input id="lease-source-search" type="search" x-model="leasePickerSearch" x-on:input="resetLeasePickerSelection()"
                            placeholder="Search dealer, reference or site address" />
                    </div>
                    <div class="ui-field">
                        <label class="ui-field-label" for="lease-filter-term">Remaining validity</label>
                        <x-ui.select id="lease-filter-term" x-model="leasePickerTerm" x-on:change="resetLeasePickerSelection()">
                            <option value="">All</option>
                            <option value="expiring">6 months or less</option>
                            <option value="valid">More than 6 months</option>
                        </x-ui.select>
                    </div>
                </div>
                <div class="ui-table-wrap dd-lease-picker-table">
                    <table class="ui-table">
                        <thead><tr>
                            @foreach (['dealer' => 'Dealer/s', 'address' => 'Site Address', 'applicable_end_date' => 'Validity'] as $key => $label)
                                @if ($key === 'address')
                                    <th scope="col">Facility Hub</th>
                                @endif
                                <th scope="col" :aria-sort="leasePickerSort === '{{ $key }}' ? (leasePickerDirection === 'asc' ? 'ascending' : 'descending') : 'none'"><button type="button" class="dd-lease-picker-sort" @click="sortLeasePicker('{{ $key }}')">{{ $label }} <x-icons.chevron-down width="15" height="15" aria-hidden="true" x-bind:class="{ 'rotate-180': leasePickerSort === '{{ $key }}' && leasePickerDirection === 'asc' }" /></button></th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            <template x-for="option in pagedLeaseOptions" :key="option.id">
                                <tr :class="{ 'is-selected': leasePickerSelection?.id === option.id }">
                                    <td>
                                        <label class="dd-lease-picker-dealer">
                                            <input type="checkbox" :checked="leasePickerSelection?.id === option.id" @change="toggleLeasePickerSelection(option)">
                                            <span>
                                                <template x-for="dealer in option.linked_dealers" :key="dealer.id">
                                                    <strong x-text="dealer.name"></strong>
                                                </template>
                                            </span>
                                        </label>
                                    </td>
                                    <td x-text="option.facility_hub"></td>
                                    <td x-text="[option.address, option.city, option.region].filter(Boolean).join(', ')"></td>
                                    <td><strong :class="'dd-lease-validity-' + leasePickerValidity(option.applicable_end_date).tone" x-text="leasePickerValidity(option.applicable_end_date).label"></strong><span class="dd-lease-picker-dates" x-text="`${formatDealerDate(option.start_date, 'short')} – ${formatDealerDate(option.applicable_end_date, 'short')}`"></span></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p x-show="eligibleLeases.length === 0">No active dealer in this hub has a complete, unexpired lease available to share.</p>
                <p x-show="eligibleLeases.length > 0 && filteredLeaseOptions.length === 0" x-cloak>No leases match your filters.</p>
                <div class="dd-lease-picker-pagination" x-show="filteredLeaseOptions.length > 4" x-cloak>
                    <span x-text="`Showing ${(leasePickerPage - 1) * 4 + 1}–${Math.min(leasePickerPage * 4, filteredLeaseOptions.length)} of ${filteredLeaseOptions.length}`"></span>
                    <div><x-ui.button type="button" variant="secondary" x-bind:disabled="leasePickerPage <= 1" @click="leasePickerPage--">Previous</x-ui.button> <span x-text="`Page ${leasePickerPage} of ${leasePickerPages}`"></span> <x-ui.button type="button" variant="secondary" x-bind:disabled="leasePickerPage >= leasePickerPages" @click="leasePickerPage++">Next</x-ui.button></div>
                </div>
                <div class="ui-confirmation-row bg-transparent border-0 dd-lease-picker-confirmation"
                    x-show="filteredLeaseOptions.length > 0" x-cloak>
                    <input type="checkbox" id="lease-address-verified" class="rounded border-slate-400" x-model="leasePickerConfirmed" :disabled="!leasePickerSelection">
                    <label for="lease-address-verified">I confirm that I have checked the selected lease and its site address matches <strong x-text="dealerName.trim() || 'this dealer'"></strong>'s site.</label>
                </div>
                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" @click="$refs.leasePickerDialog.close()">Cancel</x-ui.button>
                    <x-ui.button type="button" x-bind:disabled="!leasePickerSelection || !leasePickerConfirmed" @click="confirmLeasePicker()">Confirm</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
            <x-ui.dialog id="leaseSourceConfirmDialog" x-ref="leaseSourceConfirmDialog" title="Switch to an existing lease?" size="sm">
                <p>Your pending new lease details and selected files will be removed and replaced with the existing lease when you save. You can cancel the selection to keep your current work.</p>
                <x-slot:footer>
                    <x-ui.button type="button" variant="secondary" @click="$refs.leaseSourceConfirmDialog.close()">Cancel</x-ui.button>
                    <x-ui.button type="button" @click="confirmLeaseSelection()">Continue</x-ui.button>
                </x-slot:footer>
            </x-ui.dialog>
        @endif
        {{-- Primary Property Documents --}}
        <section @class(['dd-part', 'dd-document-entry' => ! $readOnlyDnd]) aria-label="Primary Property Documents">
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
                    <div @if ($docCard['key'] === 'lease_contract_file') x-show="propertyTenure !== 'owned'" x-cloak @endif>
                    <x-ui.file-dropzone confirm-removal :locked-when="$readOnlyDnd ? null : 'leaseFieldsLocked'"
                        replaceable :document-style="! $readOnlyDnd" :view-action="! $readOnlyDnd"
                        class="dd-dealer-document-upload" download-icon-only download-when-locked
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
                        @if ($docCard['key'] === 'lease_contract_file')
                            <x-slot:beforeActions><button type="button" class="dd-inline-action-link" x-show="!leaseHistoryHidden" title="Lease contract history" aria-label="View lease contract history" aria-haspopup="dialog" aria-controls="leaseContractHistoryDialog" @click="document.getElementById('leaseContractHistoryDialog').showModal()"><x-icons.history width="16" height="16" /></button></x-slot:beforeActions>
                        @endif
                    </x-ui.file-dropzone>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Physical Site Location, Lot Area & Site Plan Blueprint --}}
        <section class="dd-part" aria-labelledby="lease-site-details-heading">
            <h3 id="lease-site-details-heading" class="dd-part-title">Site Location</h3>

            <div class="dd-form-grid dd-site-location-fields">
                <div class="ui-field">
                    <label for="lease_site_address" class="ui-field-label">
                        <span>Site Address</span>
                        <span class="ui-field-required" aria-hidden="true">*</span>
                        <span class="sr-only">(Required)</span>
                    </label>
                    <x-ui.input
                        id="lease_site_address"
                        name="lease[site_address]"
                        type="text"
                        placeholder="e.g., 123 Main Street, Lipa City"
                        :value="$formState['lease']['site_address']"
                        :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked"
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
                        :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked"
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
                    <div class="dd-field-label-row">
                        <label for="lease_city" class="ui-field-label">
                            <span>City / Municipality</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        @unless ($readOnlyDnd || ($completedView ?? false))
                            <div class="flex shrink-0 items-center" x-show="!leaseFieldsLocked" x-cloak>
                                <button
                                    type="button"
                                    class="dd-manage-trigger"
                                    aria-label="Manage city or municipality"
                                    aria-haspopup="dialog"
                                    aria-controls="manageCityPresetDialog"
                                    @click="openCityPresetDialog()"
                                >
                                    <x-icons.settings width="12" height="12" aria-hidden="true" />
                                    <span>Manage</span>
                                </button>
                            </div>
                        @endunless
                    </div>
                    <div class="ui-combobox" @click.outside="closeCityDropdown()" @keydown.escape.prevent="closeCityDropdown()">
                        <div class="ui-combobox-control">
                            <span class="ui-combobox-search-icon" aria-hidden="true">
                                <x-icons.search width="15" height="15" />
                            </span>
                            <input
                                id="lease_city"
                                type="text"
                                class="ui-input ui-combobox-input"
                                role="combobox"
                                autocomplete="off"
                                aria-autocomplete="list"
                                aria-controls="lease_city_listbox"
                                :aria-expanded="cityDropdownOpen ? 'true' : 'false'"
                                placeholder="Search city or municipality..."
                                :value="cityQuery"
                                :disabled="$readOnlyDnd"
                                x-bind:disabled="leaseFieldsLocked"
                                x-bind:aria-invalid="leaseErrors.city ? 'true' : null"
                                aria-describedby="lease_city-error"
                                @focus="openCityDropdown()"
                                @input="onCityQueryInput($event.target.value)"
                                @keydown.arrow-down.prevent="moveCityHighlight(1)"
                                @keydown.arrow-up.prevent="moveCityHighlight(-1)"
                                @keydown.enter.prevent="selectHighlightedCity()"
                            >
                            <div class="ui-combobox-actions" x-show="!leaseFieldsLocked" x-cloak>
                                <button
                                    type="button"
                                    class="ui-combobox-icon-btn"
                                    aria-label="Clear city or municipality"
                                    x-show="cityQuery !== '' || lease.city !== ''"
                                    @click="clearCitySelection()"
                                    x-cloak
                                >
                                    <x-icons.x width="14" height="14" />
                                </button>
                                <button
                                    type="button"
                                    class="ui-combobox-icon-btn"
                                    aria-label="Toggle city options"
                                    :aria-expanded="cityDropdownOpen ? 'true' : 'false'"
                                    @click="cityDropdownOpen ? closeCityDropdown() : openCityDropdown()"
                                >
                                    <span class="ui-combobox-chevron" :class="{ 'is-open': cityDropdownOpen }">
                                        <x-icons.chevron-down width="15" height="15" />
                                    </span>
                                </button>
                            </div>
                        </div>

                        <div
                            id="lease_city_listbox"
                            class="ui-combobox-menu"
                            role="listbox"
                            aria-label="City or Municipality presets"
                            x-show="cityDropdownOpen"
                            x-transition.opacity.duration.120ms
                            x-cloak
                        >
                            <ul class="ui-combobox-list">
                                <template x-for="(preset, idx) in filteredCityPresets" :key="preset.id ?? preset.city">
                                    <li role="presentation">
                                        <button
                                            type="button"
                                            role="option"
                                            class="ui-combobox-option"
                                            :aria-selected="!cityManualMode && lease.city === preset.city ? 'true' : 'false'"
                                            :class="{
                                                'is-highlighted': cityHighlightedIndex === idx,
                                                'is-selected': !cityManualMode && lease.city === preset.city
                                            }"
                                            @mouseenter="cityHighlightedIndex = idx"
                                            @mousedown.prevent="selectCityPreset(preset)"
                                        >
                                            <span style="min-width: 0; flex: 1 1 auto;">
                                                <span class="block text-[13.5px] font-semibold leading-snug text-[var(--ui-ink-strong)]" x-text="preset.city"></span>
                                                <span class="block text-[11px] font-normal leading-tight text-[var(--ui-ink-subtle)]" x-text="preset.region"></span>
                                            </span>
                                            <span
                                                class="ui-combobox-option-check"
                                                x-show="!cityManualMode && lease.city === preset.city"
                                                x-cloak
                                            >
                                                <x-icons.check width="14" height="14" />
                                            </span>
                                        </button>
                                    </li>
                                </template>
                                <li role="presentation" class="border-t border-[var(--ui-divider)]">
                                    <button
                                        type="button"
                                        role="option"
                                        class="ui-combobox-option"
                                        :aria-selected="cityManualMode ? 'true' : 'false'"
                                        :class="{
                                            'is-highlighted': cityHighlightedIndex === filteredCityPresets.length,
                                            'is-selected': cityManualMode
                                        }"
                                        @mouseenter="cityHighlightedIndex = filteredCityPresets.length"
                                        @mousedown.prevent="selectCityOther()"
                                    >
                                        <span style="min-width: 0; flex: 1 1 auto;">
                                            <span class="block text-[13.5px] font-semibold leading-snug text-[var(--ui-ink-strong)]">Other (specify manually)</span>
                                            <span class="block text-[11px] font-normal leading-tight text-[var(--ui-ink-subtle)]" x-show="filteredCityPresets.length === 0">No preset match — enter manually</span>
                                        </span>
                                        <span class="ui-combobox-option-check" x-show="cityManualMode" x-cloak>
                                            <x-icons.check width="14" height="14" />
                                        </span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="mt-2" x-show="cityManualMode" x-cloak>
                        <x-ui.input
                            id="lease_city_manual"
                            type="text"
                            placeholder="Enter city or municipality manually"
                            :disabled="$readOnlyDnd"
                            x-bind:disabled="leaseFieldsLocked || !cityManualMode"
                            x-model="lease.city"
                            x-on:input="onManualCityInput(lease.city)"
                            x-bind:aria-invalid="leaseErrors.city ? 'true' : null"
                            aria-describedby="lease_city-error"
                            aria-label="Manual City or Municipality"
                        />
                    </div>
                    <input type="hidden" name="lease[city]" :value="lease.city">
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
                        :disabled="$readOnlyDnd"
                        x-bind:disabled="leaseFieldsLocked || isRegionLockedByPreset"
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
                    <p class="ui-field-hint" x-show="isRegionLockedByPreset && !leaseFieldsLocked" x-cloak>
                        Auto-populated from the selected city preset.
                    </p>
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
        </section>

        {{-- Lease Term --}}
        <section id="lease-renewal-decision" class="dd-part dd-section-anchor" aria-labelledby="lease-commercial-terms-heading" tabindex="-1" x-show="propertyTenure !== 'owned'" x-cloak>
            <div class="dd-part-head">
                <h3 id="lease-commercial-terms-heading" class="dd-part-title">Lease Term</h3>

            </div>

            <div class="dd-part-box dd-selected-subpanel"
                x-data="{ panelSelected: false }" :class="{ 'is-selected': panelSelected }"
                @click="panelSelected = true" @click.outside="panelSelected = false" @focusin="panelSelected = true">
                @if (! $readOnlyDnd)
                    <template x-if="leaseDecisionReviewMeta && todayDate >= leaseDecisionReviewMeta.dueDateIso">
                        <x-ui.alert variant="warning" class="dd-lease-decision-alert" :toast-duration="0" :toast-dismissible="false">
                            <div class="dd-lease-decision-row">
                                <x-icons.triangle-alert width="18" height="18" aria-hidden="true" />
                                <div>
                                    <strong x-text="lease.renewal_intent ? 'Lease decision recorded' : 'Lease decision needed'"></strong>
                                    <div x-text="leaseDecisionSummary"></div>
                                </div>
                                <x-ui.button type="button" size="sm" variant="secondary" aria-haspopup="dialog"
                                    aria-controls="leaseDecisionDialog" x-bind:disabled="isSubmitting || requiresNoticeOfAward('lease-details')" x-on:click="openLeaseDecision()">Review decision</x-ui.button>
                            </div>
                        </x-ui.alert>
                    </template>
                @endif
                <div class="dd-form-grid dd-lease-terms-grid">
                    <div class="ui-field">
                        <label for="lease_start_date" class="ui-field-label">
                            <span>Lease Start Date</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <x-ui.dnd-date-input
                            id="lease_start_date"
                            name="lease[start_date]"
                            :value="$formState['lease']['start_date']"
                            :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked"
                            model="lease.start_date"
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

                    <div class="ui-field" @if ($completedView ?? false) data-dnd-expiry="{{ $formState['lease']['applicable_end_date'] ?? $formState['lease']['end_date'] }}" @else :data-dnd-expiry="editingSection === 'lease-details' ? null : applicableLeaseEndDate" @endif>
                        <label for="lease_end_date" class="ui-field-label">
                            <span>Lease End Date</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </label>
                        <x-ui.dnd-date-input
                            id="lease_end_date"
                            name="lease[end_date]"
                            :value="$formState['lease']['end_date']"
                            :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked"
                            model="lease.end_date"
                            x-bind:min="earliestLeaseEndDate"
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

                    <div class="ui-field dd-lease-pretermination-date">
                        <label for="lease_pretermination_date" class="ui-field-label">Pre-termination Date (optional)</label>
                        <x-ui.dnd-date-input id="lease_pretermination_date" name="lease[pretermination_date]"
                            :value="$formState['lease']['pretermination_date'] ?? ''" :disabled="$readOnlyDnd"
                            x-bind:disabled="leaseFieldsLocked || !lease.start_date || !lease.end_date"
                            x-bind:min="earliestLeaseEndDate || null" x-bind:max="lease.end_date || null"
                            model="lease.pretermination_date" x-on:input="onLeaseFieldChange('pretermination_date', lease.pretermination_date)"
                            x-bind:aria-invalid="leaseErrors.pretermination_date ? 'true' : null" aria-describedby="lease_pretermination_date-error" />
                        <p id="lease_pretermination_date-error" class="ui-field-error" role="alert" x-show="leaseErrors.pretermination_date" x-text="leaseErrors.pretermination_date" x-cloak></p>
                    </div>
                    <div class="ui-field">
                        <span class="ui-field-label">Pre-termination Document (optional)</span>
                        <x-ui.file-dropzone confirm-removal replaceable inline-icon-actions small-icon-actions
                            :locked-when="$readOnlyDnd ? null : 'leaseFieldsLocked || !lease.start_date || !lease.end_date'"
                            class="dd-project-upload dd-lease-pretermination-upload" download-icon-only download-when-locked
                            id="lease_pretermination_file_input" title="Upload Pre-termination Document" upload-label="Upload File" preview-label="View" model="lease.pretermination_file"
                            accept=".pdf,.png,.jpg,.jpeg" formats="PDF, PNG or JPEG" :full="false" :compact="true" :readonly="$readOnlyDnd"
                            on-change="onLeaseFileSelected('pretermination_file', $event)" on-remove="clearLeaseFile('pretermination_file', 'lease_pretermination_file_input')">
                            <x-slot:icon><x-icons.upload width="16" height="16" /></x-slot:icon>
                        </x-ui.file-dropzone>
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
                            type="number" x-bind:type="leaseFieldsLocked ? 'text' : 'number'"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            placeholder="e.g., 4,50000.00"
                            :value="$formState['lease']['monthly_rent']"
                            :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked"
                            x-bind:value="leaseFieldsLocked ? leaseRentDisplay : lease.monthly_rent"
                            x-on:input="lease.monthly_rent = $event.target.value; onLeaseFieldChange('monthly_rent', lease.monthly_rent)"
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
                            type="number" x-bind:type="leaseFieldsLocked ? 'text' : 'number'"
                            min="0"
                            max="100"
                            step="0.01"
                            inputmode="decimal"
                            placeholder="e.g., 5.0"
                            :value="$formState['lease']['annual_escalation']"
                            :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked"
                            x-bind:value="leaseFieldsLocked ? leaseRateDisplay : lease.annual_escalation"
                            x-on:input="lease.annual_escalation = $event.target.value; onLeaseFieldChange('annual_escalation', lease.annual_escalation)"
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

                    <div class="ui-field" x-data="{ escalationDateAttempted: false }">
                        <label for="lease_escalation_start_date" class="ui-field-label">
                            <span>Escalation Start Date</span>
                        </label>
                        <div class="relative">
                        <x-ui.dnd-date-input
                            id="lease_escalation_start_date"
                            name="lease[escalation_start_date]"
                            :value="$formState['lease']['escalation_start_date'] ?? ''"
                            :disabled="$readOnlyDnd" x-bind:disabled="leaseFieldsLocked || !canChooseLeaseEscalationDate"
                            model="lease.escalation_start_date"
                            x-bind:min="lease.start_date || null"
                            x-bind:max="lease.end_date || null"
                            x-on:input="onLeaseFieldChange('escalation_start_date', lease.escalation_start_date)"
                            x-bind:aria-invalid="leaseErrors.escalation_start_date ? 'true' : null"
                            aria-describedby="lease_escalation_start_date-alert lease_escalation_start_date-error"
                        />
                        @unless ($readOnlyDnd)
                            <button type="button" class="absolute inset-0 w-full" x-cloak
                                x-show="!sectionLocked && !canChooseLeaseEscalationDate"
                                aria-label="Choose escalation start date" aria-describedby="lease_escalation_start_date-alert"
                                @click="escalationDateAttempted = true"></button>
                        @endunless
                        </div>
                        @unless ($readOnlyDnd)
                            <x-ui.validation-banner id="lease_escalation_start_date-alert" hidden
                                x-bind:hidden="!escalationDateAttempted || sectionLocked || canChooseLeaseEscalationDate">
                                Enter valid lease start and end dates to choose an escalation date.
                            </x-ui.validation-banner>
                        @endunless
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
                    <p class="dd-lease-results-label">Lease Period – Original</p>
                    <div class="dd-lease-summary-grid" aria-live="polite">
                        <div class="dd-lease-stat is-term">
                            <div class="dd-lease-stat-copy">
                                <span class="dd-lease-stat-label">Total Lease Term</span>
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
                                <span class="dd-lease-stat-label">Remaining Lease Period</span>
                                <strong class="dd-lease-stat-value" x-text="leaseRemainingPeriodLabel">—</strong>
                            </div>
                            <span class="dd-lease-stat-icon" aria-hidden="true">
                                <x-icons.hourglass width="22" height="22" />
                            </span>
                        </div>
                    </div>

                    @include('dnd.dealer-development.partials.pretermination-period')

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
                            <table class="dd-escalation-table dd-lease-schedule">
                                <caption class="sr-only">Projected lease payments by date range</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Year</th>
                                        <th scope="col">Months</th>
                                        <th scope="col" class="dd-escalation-cell-amount">Lease per month</th>
                                        <th scope="col">Escalation rate</th>
                                        <th scope="col" class="dd-escalation-cell-amount">Total Lease</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in leaseEscalationForecast.rows" :key="row.periodStartIso">
                                        <tr :class="{ 'is-current-row': row.status === 'current' }"
                                            :aria-current="row.status === 'current' ? 'date' : null">
                                            <td data-label="Year" class="dd-escalation-cell-period" x-text="row.yearLabel"></td>
                                            <td data-label="Months" x-text="row.monthsLabel"></td>
                                            <td data-label="Lease per month" class="dd-escalation-cell-amount" x-text="row.monthlyRentLabel"></td>
                                            <td data-label="Escalation rate" x-text="row.escalationRateLabel"></td>
                                            <td data-label="Total Lease" class="dd-escalation-cell-amount" x-text="row.spanTotalLabel"></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th scope="row" colspan="4" x-text="leaseEscalationForecast.truncated ? 'Total for shown years' : 'Total Lease'">Total Lease</th>
                                        <td class="dd-escalation-cell-amount" x-text="leaseEscalationForecast.totalContractRentLabel"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </x-ui.disclosure-body>
                    </div>

                </div>
            </div>
        </section>
    </div>

    @unless ($readOnlyDnd || ($leaseDirectoryView ?? false))
        </template>
    @endunless

    <x-ui.dialog id="leaseContractHistoryDialog" title="Lease Contract History" size="lg">
        <div class="ui-table-wrap"><table class="ui-table"><thead><tr><th>Filename</th><th>Status</th><th>Expiry Date</th></tr></thead><tbody>
            @forelse (collect($priorLeaseTerms ?? [])->filter(fn ($term) => collect($term['documents'])->contains('label', 'Lease Contract')) as $term)
                @php $historyDocument = collect($term['documents'])->firstWhere('label', 'Lease Contract'); @endphp
                    <tr><td>@if ($historyDocument['download_url'])<a class="dd-dealer-name hover:underline" href="{{ $historyDocument['download_url'] }}">{{ $historyDocument['file_name'] }}</a>@else{{ $historyDocument['file_name'] }}@endif</td>
                        <td>{{ ! empty($term['end_date']) && $term['end_date'] < $todayDate ? 'Expired' : 'Previous' }}</td>
                        <td>{{ ! empty($term['end_date']) ? \Carbon\CarbonImmutable::parse($term['end_date'])->format('M j, Y') : '—' }}</td></tr>
            @empty
                <tr><td colspan="3">No renewed lease contracts in history.</td></tr>
            @endforelse
        </tbody></table></div>
        <x-slot:footer><x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button></x-slot:footer>
    </x-ui.dialog>

    @if (! $readOnlyDnd)
        <x-ui.dialog id="leaseDecisionDialog" title="Lease decision" size="lg" variant="info" class="dd-lease-decision-dialog" x-ref="leaseDecisionDialog"
            x-on:cancel="if (isSubmitting) $event.preventDefault()">
            <x-slot:icon><x-icons.calendar width="19" height="19" /></x-slot:icon>
            <x-slot:header><p class="dd-lease-decision-address" x-text="lease.site_address || 'Site address not recorded'"></p></x-slot:header>
            <div class="dd-lease-decision-fields">
                <div class="dd-lease-decision-expiry">
                    <div><span>Current lease ends</span><strong :class="{ 'is-near-expiry': leaseRenewalNoticeMeta && todayDate >= leaseRenewalNoticeMeta.dueDateIso }"
                        x-text="leaseRenewalNoticeMeta?.endDisplayDate || '—'"></strong></div>
                    <div><span>Remaining period</span><strong x-text="leaseDecisionRemaining"></strong></div>
                </div>
                <div class="dd-lease-decision-dealers">
                    <span x-text="leaseDecisionDealerNames.length === 1 ? 'Dealer on this lease' : 'Dealers sharing this lease'"></span>
                    <ul class="dd-lease-decision-dealer-list">
                        <template x-for="(name, index) in leaseDecisionDealerNames" :key="index"><li x-text="name"></li></template>
                    </ul>
                </div>
                <fieldset id="lease_renewal_intent" class="dd-lease-decision-options" tabindex="-1">
                    <legend class="ui-field-label">Choose a decision</legend>
                    @foreach ([
                        'renew' => ['Renew lease', 'Start a new lease term.'],
                        'extend' => ['Extend current lease', 'Add time to the current lease.'],
                        'end' => ['End at expiry', 'The lease ends on its current expiry date.'],
                    ] as $value => [$label, $description])
                        <label class="dd-lease-decision-option">
                            <input type="radio" name="lease_decision" value="{{ $value }}" x-model="decisionDraft.intent"
                                x-bind:disabled="isSubmitting" @change="decisionDraft.duration = ''; decisionDraft.startDate = ''; decisionDraft.endDate = ''; decisionDraft.contract = null; decisionDraft.error = ''; decisionDraft.confirmed = false; if ($refs.renewalContract) $refs.renewalContract.value = ''">
                            <span><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
                        </label>
                    @endforeach
                </fieldset>
                <div class="ui-field" x-show="decisionDraft.intent === 'extend'" x-cloak>
                    <label for="lease_renewal_duration" class="ui-field-label">Extension duration (months)</label>
                    <x-ui.input id="lease_renewal_duration" type="number" min="1" max="2147483647" step="1"
                        inputmode="numeric" placeholder="Enter months"
                        x-on:keydown.enter.prevent="saveLeaseDecision()" x-model="decisionDraft.duration" x-bind:disabled="isSubmitting" x-on:input="syncLeaseDecisionEndDate()"
                        x-bind:aria-invalid="decisionDraft.error ? 'true' : null" aria-describedby="lease-decision-error" />
                </div>
                <div class="ui-field" x-show="decisionDraft.intent === 'renew'" x-cloak>
                    <label for="lease_renewal_contract" class="ui-field-label">New Lease Contract <span class="ui-field-required" aria-hidden="true">*</span></label>
                    <x-ui.input id="lease_renewal_contract" x-ref="renewalContract" type="file" accept=".pdf,.png,.jpg,.jpeg"
                        x-bind:disabled="isSubmitting" @change="decisionDraft.contract = $event.target.files[0] || null; decisionDraft.confirmed = false; decisionDraft.error = ''" aria-describedby="lease-decision-error" />
                    <p class="ui-field-hint">PDF, PNG or JPEG, up to 10 MB.</p>
                </div>
                <div class="ui-field" x-show="decisionDraft.intent === 'renew'" x-cloak>
                    <label for="lease_renewal_start_date" class="ui-field-label">New Lease Start Date <span class="ui-field-required" aria-hidden="true">*</span></label>
                    <x-ui.dnd-date-input id="lease_renewal_start_date" model="decisionDraft.startDate" x-bind:disabled="isSubmitting"
                        x-on:input="decisionDraft.confirmed = false; decisionDraft.error = ''" aria-describedby="lease-decision-error" />
                </div>
                <div class="ui-field" x-show="['renew', 'extend'].includes(decisionDraft.intent)" x-cloak>
                    <label for="lease_renewal_end_date" class="ui-field-label">New lease end date <span class="ui-field-required" aria-hidden="true">*</span></label>
                    <x-ui.dnd-date-input id="lease_renewal_end_date" model="decisionDraft.endDate"
                        x-bind:disabled="isSubmitting" x-on:input="syncLeaseDecisionMonths()"
                        x-bind:aria-invalid="decisionDraft.error ? 'true' : null" aria-describedby="lease-decision-error" />
                    <p class="ui-field-hint" x-show="decisionDraft.intent === 'extend' && decisionDraft.endDate && !decisionDraft.duration" x-cloak>
                        This date does not fall on a whole-month anniversary.
                    </p>
                </div>
                <p class="dd-lease-decision-warning" x-show="decisionDraft.intent === 'end'" x-cloak>
                    <strong>Warning:</strong> The lease will end on <strong x-text="leaseRenewalNoticeMeta?.endDisplayDate"></strong>.
                    Lease reminders will stop when this decision is saved.
                </p>
                <div class="ui-confirmation-row dd-lease-decision-confirmation">
                    <input type="checkbox" id="lease-decision-confirmed" class="rounded border-slate-400" x-model="decisionDraft.confirmed" :disabled="isSubmitting || !decisionDraft.intent">
                    <label for="lease-decision-confirmed">I understand this decision applies to <span x-text="leaseDecisionDealerNames.length === 1 ? 'the lease for' : 'the shared lease for'"></span> <strong x-text="leaseDecisionDealers"></strong>.</label>
                </div>
                <p id="lease-decision-error" role="alert" class="ui-field-error" x-show="decisionDraft.error" x-text="decisionDraft.error" x-cloak></p>
            </div>
            <x-slot:footer>
                <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSubmitting">Cancel</x-ui.button>
                <x-ui.button type="button" data-save-dialog x-on:click="saveLeaseDecision()" x-bind:disabled="isSubmitting || !decisionDraft.intent || !decisionDraft.confirmed">Save decision</x-ui.button>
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
                <dt>Total Lease Term</dt>
                <dd x-text="leasePreterminationPeriod?.total ?? leaseAgreedTermLabel"></dd>
            </div>
            <div class="dd-lease-terms-dl-row">
                <dt>Remaining Lease Period</dt>
                <dd x-text="leasePreterminationPeriod?.remaining ?? leaseRemainingPeriodLabel"></dd>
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
                <dd x-text="leaseRenewalNoticeMeta ? `${leaseRenewalNoticeMeta.dueDisplayDate} (6 months before expiry)` : '—'"></dd>
            </div>
        </dl>

        <x-slot:footer>
            <x-ui.button type="button" variant="primary" data-dialog-close>
                Close
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>

    @unless ($readOnlyDnd)
        <p class="text-sm" x-show="pendingLeaseRenewal" x-cloak>
            The current signed term stays active until the new end date and signed agreement are both saved.
        </p>
        @if (! empty($priorLeaseTerms))
            <div x-show="!leaseHistoryHidden">
                @include('dnd.dealer-development.partials.prior-lease-terms', ['priorLeaseTerms' => $priorLeaseTerms])
            </div>
        @endif
        @unless ($leaseDirectoryView ?? false)
            @include('dnd.dealer-development.partials.section-actions', ['section' => 'lease-details'])
        @endunless
    @endunless
</x-ui.panel>
