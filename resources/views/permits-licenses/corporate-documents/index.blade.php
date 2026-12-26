@php
    $companyErrors = $errors->getBag('createCompany');
    $uploadErrors = $errors->getBag('uploadCorporateDocument');
@endphp

<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Corporate Documents</h1>
    </x-slot:topbar-header>

    @fragment('filter-corporate-documents')
    <div data-filter-region="corporate-documents" class="grid gap-4">
        @if (session('success'))
            <x-ui.alert variant="success" :dismissible="true">{{ session('success') }}</x-ui.alert>
        @endif

        <x-ui.panel title="Company Repository Filters" subtitle="Legal-company VAT Registration (Form 2303), SEC Registration, and General Information Sheet (GIS) shared with DND.">
            <x-slot:icon><x-icons.scroll-text width="17" height="17" /></x-slot:icon>
            <x-slot:actions>
                <x-ui.button type="button" variant="secondary" size="sm" data-dialog-open="createCompanyDialog" aria-controls="createCompanyDialog">
                    <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                    Register Legal Company
                </x-ui.button>
                <x-ui.button type="button" variant="primary" size="sm" data-dialog-open="uploadCorporateDocDialog" aria-controls="uploadCorporateDocDialog" :disabled="$allCompanies->isEmpty()">
                    <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                    Upload Corporate Document
                </x-ui.button>
            </x-slot:actions>

            <x-ui.filter-toolbar
                :action="route('permits-licenses.corporate-documents.index')"
                :reset-url="route('permits-licenses.corporate-documents.index')"
                aria-label="Filter corporate documents"
            >
                <x-ui.filter-search
                    id="corp-doc-search"
                    label="Search Legal Companies"
                    :value="$filters['search']"
                    placeholder="Company legal name, TIN, or address"
                />
                <x-ui.filter-select
                    id="corp-doc-type"
                    name="document_type"
                    label="Document Type"
                    all-label="All document types"
                    :options="$documentTypes"
                    :value="$filters['document_type']"
                    :highlighted="$filters['document_type'] !== ''"
                />
            </x-ui.filter-toolbar>
        </x-ui.panel>

        @forelse ($companies as $company)
            @php
                $docsByType = $company->corporateDocuments->groupBy('document_type');
                $visibleTypes = $filters['document_type'] !== ''
                    ? [$filters['document_type'] => $documentTypes[$filters['document_type']]]
                    : $documentTypes;
            @endphp
            <x-ui.panel :title="$company->legal_name" :subtitle="$company->legal_address">
                <x-slot:icon><x-icons.building-2 width="17" height="17" /></x-slot:icon>
                <x-slot:actions>
                    @if ($company->tin)
                        <x-ui.badge variant="neutral" size="sm">TIN: {{ $company->tin }}</x-ui.badge>
                    @endif
                    @php
                        $siteCount = $company->sites_count ?? $company->sites->count();
                    @endphp
                    <x-ui.badge variant="info" size="sm">{{ $siteCount }} {{ \Illuminate\Support\Str::plural('Site', $siteCount) }}</x-ui.badge>
                </x-slot:actions>

                <div class="grid gap-4 md:grid-cols-3">
                    @foreach ($visibleTypes as $typeKey => $typeLabel)
                        @php
                            $versions = $docsByType->get($typeKey, collect());
                            $current = $versions->firstWhere('is_current', true);
                        @endphp
                        <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-4 flex flex-col justify-between gap-3">
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="text-sm font-bold text-[var(--ui-ink-strong)]">{{ $typeLabel }}</h3>
                                    @if ($current)
                                        <x-ui.badge variant="resolved" size="sm">v{{ $current->version_number }} Current</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="pending" size="sm">Not Uploaded</x-ui.badge>
                                    @endif
                                </div>

                                @if ($current)
                                    <p class="mt-2 text-xs font-semibold text-[var(--ui-ink)]">{{ $current->document_label }}</p>
                                    <dl class="mt-1.5 grid gap-0.5 text-xs text-[var(--ui-ink-muted)]">
                                        @if ($current->document_number)
                                            <div><dt class="inline font-semibold">Ref #:</dt> <dd class="inline">{{ $current->document_number }}</dd></div>
                                        @endif
                                        @if ($current->filing_date)
                                            <div><dt class="inline font-semibold">Filed:</dt> <dd class="inline">{{ $current->filing_date->format('F j, Y') }}</dd></div>
                                        @endif
                                        <div><dt class="inline font-semibold">File:</dt> <dd class="inline break-all">{{ $current->downloadName() }}</dd></div>
                                        <div><dt class="inline font-semibold">Uploaded:</dt> <dd class="inline">{{ $current->created_at->timezone('Asia/Manila')->format('F j, Y') }} by {{ $current->uploader?->name ?? 'System' }}</dd></div>
                                    </dl>
                                @else
                                    <p class="mt-2 text-xs text-[var(--ui-ink-muted)]">No version on file yet. Upload to make available for DND distributor packages.</p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ui-divider)] pt-2.5">
                                @if ($current)
                                    <x-ui.button :href="route('corporate-documents.download', $current)" variant="secondary" size="sm">
                                        <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
                                        Download
                                    </x-ui.button>
                                @else
                                    <span></span>
                                @endif

                                @if ($versions->contains(fn ($ver) => ! $current || $ver->isNot($current)))
                                    <details class="w-full text-xs text-[var(--ui-ink-muted)] mt-1">
                                        <summary class="cursor-pointer font-semibold text-[var(--ui-cobalt-600)]">
                                            Version History ({{ $versions->count() }})
                                        </summary>
                                        <ul class="mt-2 space-y-1.5">
                                            @foreach ($versions as $ver)
                                                <li class="flex items-center justify-between gap-2 rounded bg-white px-2 py-1 border border-[var(--ui-divider)]">
                                                    <span>v{{ $ver->version_number }} — {{ $ver->document_label }}</span>
                                                    <a class="font-semibold text-[var(--ui-cobalt-600)] hover:underline" href="{{ route('corporate-documents.download', $ver) }}">Download</a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.panel>
        @empty
            <x-ui.panel title="No Legal Companies Yet">
                <p class="text-sm text-[var(--ui-ink-muted)]">Register a legal company to begin maintaining VAT Registration (Form 2303), SEC Registration, and GIS records.</p>
            </x-ui.panel>
        @endforelse
    </div>
    @endfragment

    <x-ui.dialog id="createCompanyDialog" title="Register Legal Company" size="md" :open="$companyErrors->any()">
        <form method="POST" action="{{ route('permits-licenses.corporate-documents.companies.store') }}" class="grid gap-4">
            @csrf
            @if ($companyErrors->any())
                <x-ui.alert variant="error" title="Please fix the following" :messages="$companyErrors->all()" />
            @endif

            <x-ui.field label="Legal Company Name" for="legal_name" error-bag="createCompany" required>
                <x-ui.input id="legal_name" name="legal_name" :value="old('legal_name')" error-bag="createCompany" required maxlength="200" />
            </x-ui.field>

            <x-ui.field label="Head Office Legal Address" for="legal_address" error-bag="createCompany" required>
                <x-ui.textarea id="legal_address" name="legal_address" :value="old('legal_address')" error-bag="createCompany" required />
            </x-ui.field>

            <x-ui.field label="Corporate Head Office TIN" for="tin" error-bag="createCompany">
                <x-ui.input id="tin" name="tin" :value="old('tin')" error-bag="createCompany" maxlength="50" placeholder="e.g. 008-451-220-00000" />
            </x-ui.field>

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button type="submit">Register Company</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>

    @include('permits-licenses.corporate-documents.upload', ['uploadAction' => route('permits-licenses.corporate-documents.store')])
</x-app-layout>
