@use('App\Models\Site')

@php($siteErrors = $errors->getBag('createSite'))

<x-ui.dialog id="onboardSiteDialog" title="Onboard Existing Operating Site" size="lg" :open="$siteErrors->any()">
    <form method="POST" action="{{ route('permits-licenses.sites.store') }}" class="grid gap-4">
        @csrf
        @if ($siteErrors->any())
            <x-ui.alert variant="error" title="Please fix the following" :messages="$siteErrors->all()" />
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Dealership Operating Name" for="site_operating_name" error-bag="createSite" required>
                <x-ui.input id="site_operating_name" name="operating_name" :value="old('operating_name')" error-bag="createSite" required maxlength="200" />
            </x-ui.field>

            <x-ui.field label="Applicant Legal Company" for="site_company_id" error-bag="createSite" required>
                <x-ui.select id="site_company_id" name="company_id" error-bag="createSite" required>
                    <option value="">Select company</option>
                    @foreach ($onboardingCompanies as $company)
                        <option value="{{ $company->id }}" @selected((string) old('company_id') === (string) $company->id)>{{ $company->legal_name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Facility Classification" for="site_classification" error-bag="createSite" required>
                <x-ui.select id="site_classification" name="facility_classification" error-bag="createSite" required>
                    @foreach (Site::CLASSIFICATIONS as $key => $label)
                        <option value="{{ $key }}" @selected(old('facility_classification', '3S') === $key)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Facility Type" for="site_facility_type" error-bag="createSite" required>
                <x-ui.select id="site_facility_type" name="facility_type" error-bag="createSite" required>
                    @foreach (Site::FACILITY_TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('facility_type', 'main') === $key)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Construction / Project Type" for="site_project_type" error-bag="createSite">
                <x-ui.select id="site_project_type" name="project_type" error-bag="createSite">
                    <option value="">Not specified</option>
                    @foreach (Site::PROJECT_TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('project_type') === $key)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Region" for="site_region" error-bag="createSite">
                <x-ui.select id="site_region" name="region" error-bag="createSite">
                    <option value="">Select region</option>
                    @foreach (Site::REGIONS as $key => $label)
                        <option value="{{ $key }}" @selected(old('region') === $key)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="City / Municipality" for="site_city" error-bag="createSite">
                <x-ui.input id="site_city" name="city" :value="old('city')" error-bag="createSite" maxlength="120" />
            </x-ui.field>

            <x-ui.field label="Gateway Area" for="site_area_id" error-bag="createSite">
                <x-ui.select id="site_area_id" name="area_id" error-bag="createSite">
                    <option value="">Unassigned</option>
                    @foreach ($onboardingAreas as $area)
                        <option value="{{ $area->id }}" @selected((string) old('area_id') === (string) $area->id)>{{ $area->name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        </div>

        <label class="flex items-center gap-2 text-sm text-[var(--ui-ink)]">
            <input type="checkbox" name="has_workshop" value="1" @checked(old('has_workshop')) class="rounded border-slate-400">
            <span>Site has a service workshop (triggers DTI permit requirement for non-3S sites)</span>
        </label>

        @if (auth()->user()->isSystemAdministrator())
            <x-ui.field label="Record Origin (Admin)" for="site_origin_type" error-bag="createSite">
                <x-ui.select id="site_origin_type" name="origin_type" error-bag="createSite">
                    @foreach (Site::ORIGINS as $key => $label)
                        <option value="{{ $key }}" @selected(old('origin_type', Site::ORIGIN_EXISTING_OPERATING) === $key)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
        @endif

        <x-ui.field label="Lease Reference Address (Used for Permit Address Verification)" for="site_lease_reference_address" error-bag="createSite" required>
            <x-ui.textarea id="site_lease_reference_address" name="lease_reference_address" :value="old('lease_reference_address')" error-bag="createSite" required placeholder="Exact site address per lease contract, including barangay, city, and 4-digit postal code" />
        </x-ui.field>

        <div class="flex justify-end gap-2 pt-2">
            <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
            <x-ui.button type="submit">Onboard Site</x-ui.button>
        </div>
    </form>
</x-ui.dialog>
