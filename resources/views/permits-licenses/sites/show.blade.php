@php
    $uploadErrors = $errors->getBag('uploadSitePermit');
    $updateSiteErrors = $errors->getBag('updateSite');
    $startBpErrors = $errors->getBag('startBusinessPermit');
    $addressCheckedTypes = \App\Models\SitePermit::ADDRESS_CHECKED_TYPES;
    $expiringTypes = \App\Models\SitePermit::EXPIRING_TYPES_REQUIRING_DATE;
    $dndHandoffTypes = \App\Models\SitePermit::DND_HANDOFF_TYPES;
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $site->operating_name }}</h1>
    </x-slot:topbar-header>

    <div
        class="grid gap-4"
        x-data="{
            permitType: @js(old('permit_type', \App\Models\SitePermit::TYPE_BFP_FSIC)),
            addressChecked: @js($addressCheckedTypes),
            expiringRequired: @js($expiringTypes),
            confirmAction: '',
            confirmTitle: '',
            confirmPrintedAddress: '',
            openUpload(type) {
                this.permitType = type;
                const dlg = document.getElementById('uploadSitePermitDialog');
                if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
            },
            openConfirmAddress(actionUrl, label, printedAddr) {
                this.confirmAction = actionUrl;
                this.confirmTitle = label;
                this.confirmPrintedAddress = printedAddr;
                const dlg = document.getElementById('confirmAddressDialog');
                if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
            }
        }"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <x-ui.button :href="route('permits-licenses.sites.index')" variant="secondary" size="sm">
                &larr; Back to Site Permits
            </x-ui.button>

            <div class="flex flex-wrap items-center gap-2">
                @if ($canManageBaseline)
                    <x-ui.button type="button" variant="secondary" size="sm" data-dialog-open="editSiteDialog" aria-controls="editSiteDialog">
                        <x-slot:icon><x-icons.pencil width="14" height="14" /></x-slot:icon>
                        Edit Site Details
                    </x-ui.button>
                @endif
                <x-ui.button type="button" variant="primary" size="sm" @click="openUpload('{{ \App\Models\SitePermit::TYPE_BFP_FSIC }}')">
                    <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                    Upload Permit / Document
                </x-ui.button>
            </div>
        </div>

        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('warning'))
            <x-ui.alert variant="warning" :dismissible="true">{{ session('warning') }}</x-ui.alert>
        @endif
        @if ($errors->getBag('default')->any())
            <x-ui.alert variant="error" title="Action Could Not Be Completed" :messages="$errors->getBag('default')->all()" />
        @endif

        {{-- Site Identity & Reference Summary --}}
        <x-ui.panel :title="$site->operating_name" :subtitle="$site->company->legal_name.' · '.$site->reference_code">
            <x-slot:icon><x-icons.building-2 width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <x-ui.badge variant="info" size="sm">{{ $site->facility_classification }}</x-ui.badge>
                @if ($site->has_workshop)
                    <x-ui.badge variant="in-progress" size="sm">Has Workshop</x-ui.badge>
                @endif
                @if ($site->project_type)
                    <x-ui.badge variant="neutral" size="sm">{{ \App\Models\Site::PROJECT_TYPES[$site->project_type] ?? $site->project_type }}</x-ui.badge>
                @endif
                <x-ui.badge :variant="$site->isExistingOperatingSite() ? 'resolved' : 'under-review'" size="sm">
                    {{ \App\Models\Site::ORIGINS[$site->origin_type] ?? $site->origin_type }}
                </x-ui.badge>
            </x-slot:actions>

            <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Lease Reference Address</dt>
                    <dd class="mt-0.5 font-medium text-[var(--ui-ink-strong)]">{{ $site->lease_reference_address ?: 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Company Legal Address</dt>
                    <dd class="mt-0.5 text-[var(--ui-ink-muted)]">{{ $site->company->legal_address }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Region &amp; City</dt>
                    <dd class="mt-0.5 text-[var(--ui-ink)]">{{ collect([$site->city, $site->region])->filter()->implode(' · ') ?: 'Not set' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-[var(--ui-ink-subtle)]">Green Prerequisite Gate</dt>
                    <dd class="mt-0.5">
                        @if ($evaluation['ready_for_business_permit'])
                            <x-ui.badge variant="resolved" size="sm" :dot="true">Ready ({{ $evaluation['resolved_count'] }}/{{ $evaluation['total_count'] }})</x-ui.badge>
                        @else
                            <x-ui.badge variant="in-progress" size="sm" :dot="true">Blocked — {{ $evaluation['blocking_count'] }} item(s) pending</x-ui.badge>
                        @endif
                    </dd>
                </div>
            </dl>
        </x-ui.panel>

        {{-- Workspace Tab Bar --}}
        <nav aria-label="Site permit sections" class="flex flex-wrap gap-2 border-b border-[var(--ui-border)] pb-2">
            <a
                href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'prerequisites']) }}"
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ $activeTab === 'prerequisites' ? 'bg-[var(--ui-navy-800)] text-white' : 'bg-white text-[var(--ui-ink)] border border-[var(--ui-border)] hover:bg-[var(--ui-surface-subtle)]' }}"
            >
                <span>Green Prerequisites &amp; Site Permits</span>
                <x-ui.badge :variant="$evaluation['ready_for_business_permit'] ? 'resolved' : 'in-progress'" size="sm">
                    {{ $evaluation['resolved_count'] }}/{{ $evaluation['total_count'] }}
                </x-ui.badge>
            </a>

            <a
                href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'dti-bir']) }}"
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ $activeTab === 'dti-bir' ? 'bg-[var(--ui-navy-800)] text-white' : 'bg-white text-[var(--ui-ink)] border border-[var(--ui-border)] hover:bg-[var(--ui-surface-subtle)]' }}"
            >
                <span>DTI / CGLI / Bond &amp; Site BIR</span>
                @if ($evaluation['dti_renewal']['rating_needed'])
                    <x-ui.badge variant="danger" size="sm">Rating Needed</x-ui.badge>
                @endif
            </a>

            <a
                href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'business-permits']) }}"
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ $activeTab === 'business-permits' ? 'bg-[var(--ui-navy-800)] text-white' : 'bg-white text-[var(--ui-ink)] border border-[var(--ui-border)] hover:bg-[var(--ui-surface-subtle)]' }}"
            >
                <span>Business Permits &amp; Renewals</span>
                <x-ui.badge variant="info" size="sm">{{ $site->businessPermitApplications->count() }}</x-ui.badge>
            </a>
        </nav>

        {{-- Active Tab Content --}}
        @if ($activeTab === 'prerequisites')
            @include('permits-licenses.sites.partials.prerequisites-tab')
        @elseif ($activeTab === 'dti-bir')
            @include('permits-licenses.sites.partials.dti-bir-tab')
        @else
            @include('permits-licenses.sites.partials.business-permits-tab')
        @endif

        {{-- Upload / Replace Permit Dialog --}}
        <x-ui.dialog id="uploadSitePermitDialog" title="Upload Permit / Compliance Document" size="lg" :open="$uploadErrors->any()">
            <form method="POST" action="{{ route('permits-licenses.sites.permits.store', $site) }}" enctype="multipart/form-data" class="grid gap-4">
                @csrf
                @if ($uploadErrors->any())
                    <x-ui.alert variant="error" title="Please fix the following" :messages="$uploadErrors->all()" />
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Document / Permit Type" for="permit_type_select" error-bag="uploadSitePermit" required>
                        <x-ui.select id="permit_type_select" name="permit_type" x-model="permitType" error-bag="uploadSitePermit" required>
                            @foreach ($permitTypes as $key => $label)
                                @if (! in_array($key, $dndHandoffTypes, true) || $canManageBaseline)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endif
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>

                    <div x-show="permitType !== '{{ \App\Models\SitePermit::TYPE_BIR_REGISTRATION_OCN }}'">
                        <x-ui.field label="Permit / Policy / Reference Number" for="permit_number_input" error-bag="uploadSitePermit" required>
                            <x-ui.input id="permit_number_input" name="permit_number" :value="old('permit_number')" error-bag="uploadSitePermit" maxlength="120" />
                        </x-ui.field>
                    </div>
                </div>

                {{-- BIR OCN & TIN fields --}}
                <div class="grid gap-4 sm:grid-cols-2" x-show="permitType === '{{ \App\Models\SitePermit::TYPE_BIR_REGISTRATION_OCN }}'" x-cloak>
                    <x-ui.field label="BIR Official Certificate Number (OCN)" for="bir_ocn_input" error-bag="uploadSitePermit" required>
                        <x-ui.input id="bir_ocn_input" name="bir_ocn" :value="old('bir_ocn')" error-bag="uploadSitePermit" maxlength="120" placeholder="No expiry per workbook" />
                    </x-ui.field>
                    <x-ui.field label="Site / Branch TIN" for="bir_tin_input" error-bag="uploadSitePermit" required>
                        <x-ui.input id="bir_tin_input" name="bir_tin" :value="old('bir_tin')" error-bag="uploadSitePermit" maxlength="50" placeholder="e.g. 008-451-220-00001" />
                    </x-ui.field>
                </div>

                {{-- Dates --}}
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field label="Issued Date" for="permit_issued_date" error-bag="uploadSitePermit">
                        <x-ui.input id="permit_issued_date" type="date" name="issued_date" :value="old('issued_date')" error-bag="uploadSitePermit" />
                    </x-ui.field>

                    <div x-show="permitType !== '{{ \App\Models\SitePermit::TYPE_BIR_REGISTRATION_OCN }}'">
                        <x-ui.field label="Validity / Expiry Date" for="permit_expiry_date" error-bag="uploadSitePermit">
                            <x-ui.input id="permit_expiry_date" type="date" name="expiry_date" :value="old('expiry_date')" error-bag="uploadSitePermit" />
                        </x-ui.field>
                    </div>
                </div>

                {{-- DTI Star Rating --}}
                <div x-show="permitType === '{{ \App\Models\SitePermit::TYPE_DTI_PERMIT }}'" x-cloak>
                    <x-ui.field label="DTI Accreditation Star Rating (1–5)" for="dti_star_rating_select" error-bag="uploadSitePermit" hint="Leave blank to flag 'Rating needed'. A 5-star rating requires a Performance Bond for DTI renewal.">
                        <x-ui.select id="dti_star_rating_select" name="dti_star_rating" error-bag="uploadSitePermit">
                            <option value="">Not yet rated (show Rating needed)</option>
                            @foreach ([1, 2, 3, 4, 5] as $stars)
                                <option value="{{ $stars }}" @selected((string) old('dti_star_rating') === (string) $stars)>{{ $stars }} {{ \Illuminate\Support\Str::plural('Star', $stars) }}{{ $stars === 5 ? ' (Requires Performance Bond)' : '' }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                </div>

                {{-- PCO Fields --}}
                <div class="grid gap-3 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3" x-show="permitType === '{{ \App\Models\SitePermit::TYPE_PCO_DENR_ACCREDITATION }}'" x-cloak>
                    <x-ui.field label="Accredited Pollution Control Officer (PCO) Full Name" for="pco_name_input" error-bag="uploadSitePermit" required>
                        <x-ui.input id="pco_name_input" name="pco_name" :value="old('pco_name')" error-bag="uploadSitePermit" maxlength="180" />
                    </x-ui.field>

                    <label class="flex items-start gap-2 text-xs text-[var(--ui-ink)]">
                        <input type="checkbox" name="pco_covered_site_confirmed" value="1" @checked(old('pco_covered_site_confirmed')) class="mt-0.5 rounded border-slate-400">
                        <span>I confirm this DENR PCO Certificate of Accreditation explicitly covers <strong>{{ $site->operating_name }}</strong>.</span>
                    </label>
                </div>

                {{-- Address Verification Field --}}
                <div class="grid gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3" x-show="addressChecked.includes(permitType)">
                    <div class="text-xs text-[var(--ui-ink-muted)]">
                        <strong>Site Lease Reference Address:</strong> {{ $site->lease_reference_address ?: 'Not recorded on site' }}
                    </div>
                    <x-ui.field label="Address Printed on Uploaded Permit (Verbatim)" for="printed_address_input" error-bag="uploadSitePermit" required hint="Enter the exact address printed on the permit. Spacing-only differences show a notice; missing ZIP shows a warning; material differences keep the permit Pending.">
                        <x-ui.textarea id="printed_address_input" name="printed_address" :value="old('printed_address', $site->lease_reference_address)" error-bag="uploadSitePermit" />
                    </x-ui.field>
                </div>

                <x-ui.field label="Document File (PDF, JPG, PNG — max 10 MB)" for="permit_file_input" error-bag="uploadSitePermit" required>
                    <x-ui.file-input id="permit_file_input" name="permit_file" error-bag="uploadSitePermit" accept=".pdf,.jpg,.jpeg,.png" required />
                </x-ui.field>

                <x-ui.field label="Notes" for="permit_notes_input" error-bag="uploadSitePermit">
                    <x-ui.textarea id="permit_notes_input" name="notes" :value="old('notes')" error-bag="uploadSitePermit" />
                </x-ui.field>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="submit">Save Document Version</x-ui.button>
                </div>
            </form>
        </x-ui.dialog>

        {{-- Confirm Same Site Address Override Dialog --}}
        <x-ui.dialog id="confirmAddressDialog" title="Confirm Same-Site Address Discrepancy" size="md">
            <form method="POST" :action="confirmAction" class="grid gap-4">
                @csrf
                <p class="text-xs font-semibold text-[var(--ui-ink-strong)]" x-text="confirmTitle"></p>

                <div class="grid gap-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs">
                    <div>
                        <span class="font-bold text-[var(--ui-ink-subtle)]">Lease Reference Address:</span>
                        <p class="mt-0.5 text-[var(--ui-ink-strong)]">{{ $site->lease_reference_address ?: 'Not set' }}</p>
                    </div>
                    <div class="border-t border-[var(--ui-divider)] pt-2">
                        <span class="font-bold text-[var(--ui-ink-subtle)]">Printed Permit Address:</span>
                        <p class="mt-0.5 text-[var(--ui-ink-strong)]" x-text="confirmPrintedAddress"></p>
                    </div>
                </div>

                <x-ui.field label="Explanation Confirming Same Site" for="confirm_address_reason" required hint="Your name, timestamp, and explanation will be retained in the audit record. If this permit belongs to another site, cancel and upload a corrected file instead.">
                    <x-ui.textarea id="confirm_address_reason" name="reason" required minlength="10" maxlength="1000" placeholder="e.g. LGU uses old street name alias for the same building lot covered by the lease contract." />
                </x-ui.field>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary">Confirm Same Site</x-ui.button>
                </div>
            </form>
        </x-ui.dialog>

        {{-- Edit Site Dialog (Existing Operating Site or Admin) --}}
        @if ($canManageBaseline)
            <x-ui.dialog id="editSiteDialog" title="Edit Site Baseline Details" size="lg" :open="$updateSiteErrors->any()">
                <form method="POST" action="{{ route('permits-licenses.sites.update', $site) }}" class="grid gap-4">
                    @csrf
                    @method('PUT')
                    @if ($updateSiteErrors->any())
                        <x-ui.alert variant="error" title="Please fix the following" :messages="$updateSiteErrors->all()" />
                    @endif

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field label="Dealership Operating Name" for="edit_operating_name" error-bag="updateSite" required>
                            <x-ui.input id="edit_operating_name" name="operating_name" :value="old('operating_name', $site->operating_name)" error-bag="updateSite" required />
                        </x-ui.field>

                        <x-ui.field label="Legal Company" for="edit_company_id" error-bag="updateSite" required>
                            <x-ui.select id="edit_company_id" name="company_id" error-bag="updateSite" required>
                                @foreach ($companies as $company)
                                    <option value="{{ $company->id }}" @selected((string) old('company_id', $site->company_id) === (string) $company->id)>{{ $company->legal_name }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field label="Facility Classification" for="edit_classification" error-bag="updateSite" required>
                            <x-ui.select id="edit_classification" name="facility_classification" error-bag="updateSite" required>
                                @foreach ($classifications as $key => $label)
                                    <option value="{{ $key }}" @selected(old('facility_classification', $site->facility_classification) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field label="Facility Type" for="edit_facility_type" error-bag="updateSite" required>
                            <x-ui.select id="edit_facility_type" name="facility_type" error-bag="updateSite" required>
                                @foreach ($facilityTypes as $key => $label)
                                    <option value="{{ $key }}" @selected(old('facility_type', $site->facility_type) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field label="Construction / Project Type" for="edit_project_type" error-bag="updateSite">
                            <x-ui.select id="edit_project_type" name="project_type" error-bag="updateSite">
                                <option value="">Not specified</option>
                                @foreach ($projectTypes as $key => $label)
                                    <option value="{{ $key }}" @selected(old('project_type', $site->project_type) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field label="Region" for="edit_region" error-bag="updateSite">
                            <x-ui.select id="edit_region" name="region" error-bag="updateSite">
                                <option value="">Select region</option>
                                @foreach ($regions as $key => $label)
                                    <option value="{{ $key }}" @selected(old('region', $site->region) === $key)>{{ $label }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>

                        <x-ui.field label="City / Municipality" for="edit_city" error-bag="updateSite">
                            <x-ui.input id="edit_city" name="city" :value="old('city', $site->city)" error-bag="updateSite" />
                        </x-ui.field>

                        <x-ui.field label="Gateway Area" for="edit_area_id" error-bag="updateSite">
                            <x-ui.select id="edit_area_id" name="area_id" error-bag="updateSite">
                                <option value="">Unassigned</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}" @selected((string) old('area_id', $site->area_id) === (string) $area->id)>{{ $area->name }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-[var(--ui-ink)]">
                        <input type="checkbox" name="has_workshop" value="1" @checked(old('has_workshop', $site->has_workshop)) class="rounded border-slate-400">
                        <span>Site has a service workshop</span>
                    </label>

                    <x-ui.field label="Lease Reference Address" for="edit_lease_address" error-bag="updateSite" required hint="Changing this address automatically re-checks all active site permits against the updated reference.">
                        <x-ui.textarea id="edit_lease_address" name="lease_reference_address" :value="old('lease_reference_address', $site->lease_reference_address)" error-bag="updateSite" required />
                    </x-ui.field>

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                        <x-ui.button type="submit">Save Site Details</x-ui.button>
                    </div>
                </form>
            </x-ui.dialog>
        @endif
    </div>
</x-app-layout>
