@php
    $updateSiteErrors = $errors->getBag('updateSite');
    $dealerLocation = trim((string) ($site->isDndProposal() ? $site->lease?->site_address : $site->lease_reference_address));
    $dealerRef = $site->dealerApplication?->reference_code ?: $site->reference_code;
    $supportingUploadedCount = collect($supportingCorporateDocs)->where('available', true)->count();
    $supportingTotalCount = count($supportingCorporateDocs);
    $dealerClosed = config('compliance.features.dealer_operational_status') && $site->isDealerClosed();
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Compliance</h1>
    </x-slot:topbar-header>

    <div class="pl-permit-page grid w-full max-w-none gap-4">
        @if ($dealerClosed)
            <div class="ui-alert ui-alert-warning" role="status"><div class="ui-alert-content">Dealer closed. Permit work and requests are paused; existing records remain available.</div></div>
        @endif
        <header class="dr-overview pl-dealer-overview">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                        <h1>{{ $site->operating_name }}</h1>
                        @if ($dealerRef)
                            <span class="dr-site-chip pl-dealer-reference">{{ $dealerRef }}</span>
                        @endif
                        @if ($site->facility_classification)
                            <span class="dr-site-chip">
                                {{ $site->facility_classification }}{{ in_array($site->facility_classification, ['1S', '2S', '3S'], true) ? ' Dealership' : '' }}
                            </span>
                        @endif
                        @if (config('compliance.features.dealer_operational_status'))
                            <span @class(['dr-site-chip dd-dealer-status-chip', 'is-closed' => $dealerClosed])>
                                @if ($dealerClosed)
                                    <x-icons.lock-keyhole width="14" height="14" aria-hidden="true" /> Closed
                                @else
                                    <x-icons.circle-check width="14" height="14" aria-hidden="true" /> Active
                                @endif
                            </span>
                        @endif
                    </div>
                <nav aria-label="Dealership compliance sections" class="ml-auto flex flex-wrap items-center justify-end gap-2">
                    <a
                        href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']) }}"
                        class="ui-btn ui-btn-sm {{ $activeTab === 'supporting-documents' ? 'ui-btn-primary' : 'ui-btn-secondary' }}"
                        @if ($activeTab === 'supporting-documents') aria-current="page" @endif
                    >
                        <span>DND Documents</span>
                        <x-ui.badge :variant="$supportingUploadedCount === $supportingTotalCount ? 'resolved' : 'in-progress'" size="sm">
                            {{ $supportingUploadedCount }}/{{ $supportingTotalCount }}
                        </x-ui.badge>
                    </a>

                    <a
                        href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']) }}"
                        class="ui-btn ui-btn-sm {{ $activeTab === 'permits' ? 'ui-btn-primary' : 'ui-btn-secondary' }}"
                        @if ($activeTab === 'permits') aria-current="page" @endif
                    >
                        <span>Permits</span>
                        <x-ui.badge id="bp-tab-progress" :variant="$evaluation['ready_for_business_permit'] ? 'resolved' : 'in-progress'" size="sm">
                            {{ $evaluation['resolved_count'] }}/{{ $evaluation['total_count'] }}
                        </x-ui.badge>
                    </a>
                </nav>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <div class="dd-completed-overview-meta">
                        @if (filled($site->company?->legal_name))
                            <span class="dr-company-name">{{ $site->company->legal_name }}</span>
                        @endif
                        @if ($dealerLocation !== '')
                            <span class="dd-completed-overview-location">
                                <x-icons.map-pin width="14" height="14" aria-hidden="true" />
                                <span>{{ $dealerLocation }}</span>
                            </span>
                        @endif
                    </div>
                    @if ($canManageBaseline && ! $dealerClosed)
                        <x-ui.button type="button" variant="secondary" size="sm" class="ml-auto shrink-0" data-dialog-open="editSiteDialog" aria-controls="editSiteDialog">
                            <x-slot:icon><x-icons.pencil width="14" height="14" /></x-slot:icon>
                            Edit Site Details
                        </x-ui.button>
                    @endif
                </div>
        </header>

        @if (session('business_permit_unlocked'))
            <x-ui.toast variant="success" title="Business Permit unlocked">All checklist requirements are complete. You can now fill out and upload the Business Permit.</x-ui.toast>
        @elseif (session('success') || session('directory_status'))
            <x-ui.toast variant="success">{{ session('success') ?? session('directory_status') }}</x-ui.toast>
        @endif
        @if (session('warning'))
            <x-ui.toast variant="warning">{{ session('warning') }}</x-ui.toast>
        @endif
        @if ($errors->getBag('default')->any())
            <x-ui.toast variant="error" title="Action Could Not Be Completed" :messages="$errors->getBag('default')->all()" :duration="0" />
        @endif

        {{-- Active Split Content --}}
        @if ($activeTab === 'supporting-documents')
            @include('permits-licenses.sites.partials.supporting-documents-tab')
        @else
            @include('permits-licenses.sites.partials.permits-sections-tab')
        @endif

        {{-- Edit Site Dialog (Existing Operating Site or Admin) --}}
        @if ($canManageBaseline && ! $dealerClosed)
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
