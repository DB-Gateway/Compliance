@php
    $updateSiteErrors = $errors->getBag('updateSite');
    $dealerLocation = collect([$site->city, $site->region])->filter()->implode(', ');
    $dealerRef = $site->dealerApplication?->reference_code ?: $site->reference_code;
    $supportingUploadedCount = collect($supportingCorporateDocs)->where('available', true)->count();
    $supportingTotalCount = count($supportingCorporateDocs);
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">{{ $site->operating_name }}</h1>
    </x-slot:topbar-header>

    <div class="pl-permit-page grid w-full gap-4">
        {{-- Dealership Identity Header Card (same layout as before) --}}
        <header class="dr-overview">
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="dr-site-icon" aria-hidden="true"><x-icons.building-2 width="20" height="20" /></span>
                        <div class="min-w-0">
                            <h1>{{ $site->operating_name }}</h1>
                            <p>{{ $site->company?->legal_name ?: 'Company not recorded' }}</p>
                        </div>
                    </div>
                    <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                        @if ($dealerRef)
                            <span class="dr-site-chip bg-[var(--ui-navy-900)] font-mono font-bold text-white">
                                <x-icons.tag width="12" height="12" aria-hidden="true" /> {{ $dealerRef }}
                            </span>
                        @endif
                        @if ($site->facility_classification)
                            <span class="dr-site-chip bg-[var(--ui-cobalt-soft)] text-[var(--ui-cobalt-700)]">
                                {{ $site->facility_classification }}{{ in_array($site->facility_classification, ['1S', '2S', '3S'], true) ? ' Dealership' : '' }}
                            </span>
                        @endif
                        @if ($dealerLocation !== '')
                            <span class="dr-site-chip bg-[var(--ui-surface-subtle)]">
                                <x-icons.map-pin width="12" height="12" aria-hidden="true" /> {{ $dealerLocation }}
                            </span>
                        @endif
                    </div>
                </div>

                @if ($canManageBaseline)
                    <x-ui.button type="button" variant="secondary" size="sm" data-dialog-open="editSiteDialog" aria-controls="editSiteDialog">
                        <x-slot:icon><x-icons.pencil width="14" height="14" /></x-slot:icon>
                        Edit Site Details
                    </x-ui.button>
                @endif
            </div>

            <nav aria-label="Dealership compliance sections" class="flex flex-wrap items-center gap-2 border-t border-[var(--ui-divider)] pt-2.5">
                <a
                    href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'supporting-documents']) }}"
                    class="inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-sm font-semibold transition {{ $activeTab === 'supporting-documents' ? 'bg-[var(--ui-navy-800)] text-white' : 'bg-[var(--ui-surface-subtle)] text-[var(--ui-ink)] border border-[var(--ui-border)] hover:bg-white' }}"
                    @if ($activeTab === 'supporting-documents') aria-current="page" @endif
                >
                    <x-icons.file-text width="15" height="15" aria-hidden="true" />
                    <span>Supporting Documents</span>
                    <x-ui.badge :variant="$supportingUploadedCount === $supportingTotalCount ? 'resolved' : 'in-progress'" size="sm">
                        {{ $supportingUploadedCount }}/{{ $supportingTotalCount }}
                    </x-ui.badge>
                </a>

                <a
                    href="{{ route('permits-licenses.sites.show', ['site' => $site, 'tab' => 'permits']) }}"
                    class="inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-sm font-semibold transition {{ $activeTab === 'permits' ? 'bg-[var(--ui-navy-800)] text-white' : 'bg-[var(--ui-surface-subtle)] text-[var(--ui-ink)] border border-[var(--ui-border)] hover:bg-white' }}"
                    @if ($activeTab === 'permits') aria-current="page" @endif
                >
                    <x-icons.shield width="15" height="15" aria-hidden="true" />
                    <span>Permits</span>
                    <x-ui.badge :variant="$evaluation['ready_for_business_permit'] ? 'resolved' : 'in-progress'" size="sm">
                        {{ $evaluation['resolved_count'] }}/{{ $evaluation['total_count'] }}
                    </x-ui.badge>
                </a>
            </nav>
        </header>

        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('warning'))
            <x-ui.alert variant="warning" :dismissible="true">{{ session('warning') }}</x-ui.alert>
        @endif
        @if ($errors->getBag('default')->any())
            <x-ui.alert variant="error" title="Action Could Not Be Completed" :messages="$errors->getBag('default')->all()" />
        @endif

        {{-- Active Split Content --}}
        @if ($activeTab === 'supporting-documents')
            @include('permits-licenses.sites.partials.supporting-documents-tab')
        @else
            @include('permits-licenses.sites.partials.permits-sections-tab')
        @endif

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
