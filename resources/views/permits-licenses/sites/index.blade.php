@php
    $siteErrors = $errors->getBag('createSite');
    $companyOptions = $companies->pluck('legal_name', 'id')->all();
    $readinessOptions = [
        'ready' => 'Green Gate Ready',
        'blocked' => 'Green Gate Blocked',
        'expiring' => 'Expiring / Expired Permits',
        'address_pending' => 'Address Review Pending',
    ];
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Permits</h1>
    </x-slot:topbar-header>

    <div class="grid gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.panel title="Filters" subtitle="Network-wide dealership sites, green prerequisite gate readiness, and Business Permit status.">
            <x-slot:icon><x-icons.shield width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <x-ui.button type="button" variant="primary" size="sm" data-dialog-open="onboardSiteDialog" aria-controls="onboardSiteDialog" :disabled="$companies->isEmpty()">
                    <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                    Onboard Existing Site
                </x-ui.button>
            </x-slot:actions>

            <x-ui.filter-toolbar
                :action="route('permits-licenses.sites.index')"
                :reset-url="route('permits-licenses.sites.index')"
                aria-label="Filter dealership sites"
            >
                <x-ui.filter-search
                    id="site-permit-search"
                    label="Search Sites"
                    :value="$filters['search']"
                    placeholder="Site name, reference, company, or address"
                />

                <x-ui.filter-select
                    id="site-permit-company"
                    name="company_id"
                    label="Legal Company"
                    all-label="All companies"
                    :options="$companyOptions"
                    :value="$filters['company_id']"
                    :highlighted="$filters['company_id'] !== ''"
                />

                <x-ui.filter-select
                    id="site-permit-origin"
                    name="origin"
                    label="Site Origin"
                    all-label="All origins"
                    :options="$origins"
                    :value="$filters['origin']"
                    :highlighted="$filters['origin'] !== ''"
                />

                <x-ui.filter-select
                    id="site-permit-readiness"
                    name="readiness"
                    label="Compliance Attention"
                    all-label="All statuses"
                    :options="$readinessOptions"
                    :value="$filters['readiness']"
                    :highlighted="$filters['readiness'] !== ''"
                />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        <x-ui.table caption="Dealership site permits directory">
            <x-slot:head>
                <tr>
                    <th scope="col">Reference</th>
                    <th scope="col">Site &amp; Legal Company</th>
                    <th scope="col">Classification &amp; Origin</th>
                    <th scope="col">Green Gate</th>
                    <th scope="col">Alerts</th>
                    <th scope="col">Latest Business Permit</th>
                    <th scope="col">Actions</th>
                </tr>
            </x-slot:head>

            @foreach ($rows as $row)
                @php
                    $site = $row['site'];
                    $eval = $row['evaluation'];
                    $latestBp = $row['latest_bp'];
                @endphp
                <tr>
                    <td data-label="Reference">
                        <span class="ui-table-ref">{{ $site->reference_code }}</span>
                    </td>
                    <td data-label="Site &amp; Legal Company">
                        <div class="font-semibold text-[var(--ui-ink-strong)]">{{ $site->operating_name }}</div>
                        <div class="text-xs text-[var(--ui-ink-muted)]">{{ $site->company?->legal_name ?? 'Company not yet selected' }}</div>
                        @if ($site->lease_reference_address)
                            <div class="text-xs text-[var(--ui-ink-subtle)]">{{ $site->lease_reference_address }}</div>
                        @endif
                    </td>
                    <td data-label="Classification &amp; Origin">
                        <div class="flex flex-wrap gap-1">
                            <x-ui.badge variant="info" size="sm">{{ $site->facility_classification }}</x-ui.badge>
                            @if ($site->project_type)
                                <x-ui.badge variant="neutral" size="sm">{{ \App\Models\Site::PROJECT_TYPES[$site->project_type] ?? $site->project_type }}</x-ui.badge>
                            @endif
                        </div>
                        <div class="mt-1 text-xs text-[var(--ui-ink-muted)]">
                            {{ \App\Models\Site::ORIGINS[$site->origin_type] ?? $site->origin_type }}
                        </div>
                    </td>
                    <td data-label="Green Gate">
                        @if ($eval['ready_for_business_permit'])
                            <x-ui.badge variant="resolved" size="sm" :dot="true">Ready ({{ $eval['resolved_count'] }}/{{ $eval['total_count'] }})</x-ui.badge>
                        @else
                            <x-ui.badge variant="in-progress" size="sm" :dot="true">Blocked ({{ $eval['blocking_count'] }} remaining)</x-ui.badge>
                        @endif
                    </td>
                    <td data-label="Alerts">
                        <div class="flex flex-wrap gap-1">
                            @if ($eval['expired_count'] > 0)
                                <x-ui.badge variant="danger" size="sm">{{ $eval['expired_count'] }} Expired</x-ui.badge>
                            @endif
                            @if ($eval['expiring_count'] > 0)
                                <x-ui.badge variant="in-progress" size="sm">{{ $eval['expiring_count'] }} Expiring</x-ui.badge>
                            @endif
                            @if ($eval['address_pending_count'] > 0)
                                <x-ui.badge variant="danger" size="sm">{{ $eval['address_pending_count'] }} Addr Review</x-ui.badge>
                            @endif
                            @if ($eval['expired_count'] === 0 && $eval['expiring_count'] === 0 && $eval['address_pending_count'] === 0)
                                <span class="text-xs text-[var(--ui-ink-subtle)]">None</span>
                            @endif
                        </div>
                    </td>
                    <td data-label="Latest Business Permit">
                        @if ($latestBp)
                            <x-ui.badge :variant="$latestBp->isIssued() ? 'resolved' : ($latestBp->status === 'lgu_correction_required' ? 'danger' : 'info')" size="sm">
                                {{ \App\Models\BusinessPermitApplication::STATUSES[$latestBp->status] ?? $latestBp->status }} ({{ $latestBp->permit_year }})
                            </x-ui.badge>
                            @if ($latestBp->isIssued())
                                <div class="mt-1 text-xs text-[var(--ui-ink-muted)]">
                                    {{ $latestBp->isLtoBusinessPermitReady() ? 'LTO Ready (Valid + Receipt + CTC)' : 'Pending Receipt / CTC' }}
                                </div>
                            @endif
                        @else
                            <span class="text-xs text-[var(--ui-ink-subtle)]">No application yet</span>
                        @endif
                    </td>
                    <td data-label="Actions">
                        <x-ui.button :href="route('permits-licenses.sites.show', $site)" variant="secondary" size="sm">
                            Manage Permits
                        </x-ui.button>
                    </td>
                </tr>
            @endforeach

            @if ($rows->isEmpty())
                <x-slot:empty>
                    No dealership sites match the current filters.
                    @if ($companies->isEmpty())
                        Register a legal company in Corporate Documents first, then onboard an existing site here.
                    @endif
                </x-slot:empty>
            @endif
        </x-ui.table>
    </div>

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
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected((string) old('company_id') === (string) $company->id)>{{ $company->legal_name }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Facility Classification" for="site_classification" error-bag="createSite" required>
                    <x-ui.select id="site_classification" name="facility_classification" error-bag="createSite" required>
                        @foreach ($classifications as $key => $label)
                            <option value="{{ $key }}" @selected(old('facility_classification', '3S') === $key)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Facility Type" for="site_facility_type" error-bag="createSite" required>
                    <x-ui.select id="site_facility_type" name="facility_type" error-bag="createSite" required>
                        @foreach ($facilityTypes as $key => $label)
                            <option value="{{ $key }}" @selected(old('facility_type', 'main') === $key)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Construction / Project Type" for="site_project_type" error-bag="createSite">
                    <x-ui.select id="site_project_type" name="project_type" error-bag="createSite">
                        <option value="">Not specified</option>
                        @foreach ($projectTypes as $key => $label)
                            <option value="{{ $key }}" @selected(old('project_type') === $key)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field label="Region" for="site_region" error-bag="createSite">
                    <x-ui.select id="site_region" name="region" error-bag="createSite">
                        <option value="">Select region</option>
                        @foreach ($regions as $key => $label)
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
                        @foreach ($areas as $area)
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
                        @foreach ($origins as $key => $label)
                            <option value="{{ $key }}" @selected(old('origin_type', \App\Models\Site::ORIGIN_EXISTING_OPERATING) === $key)>{{ $label }}</option>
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
</x-app-layout>
