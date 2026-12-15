@php
    $site = $renewal['site'];
    $location = collect([$site->city, $site->region])->filter()->implode(', ');
    $status = $renewal['status'];
    $file = $renewal['current_file'];
    $info = $renewal['info'];
    $prerequisites = $renewal['prerequisites'];
    $summary = $renewal['prerequisites_summary'];
    $renewalErrors = $errors->renewalUpload;
    $hasUploadErrors = $renewalErrors->any();

    $permitNumberError = $renewalErrors->first('permit_number');
    $expiryDateError = $renewalErrors->first('expiry_date');
    $expiryOverrideError = $renewalErrors->first('expiry_override_confirmed');
    $pcoNameError = $renewalErrors->first('pco_name');
    $pcoSiteError = $renewalErrors->first('pco_covered_site_confirmed');
    $permitFileError = $renewalErrors->first('permit_file');

    $expiryToneClass = match ($status['state']) {
        'expired', 'missing' => 'is-danger',
        'expiring' => 'is-warning',
        'valid' => 'is-success',
        default => '',
    };
@endphp

<x-app-layout>
    <x-slot:page-title>{{ $pageTitle }}</x-slot:page-title>

    <x-slot:topbar-header>
        <span class="gateway-topbar-title">Renewals</span>
    </x-slot:topbar-header>

    <div class="dr-page" x-data="{}">
        <header class="dr-overview pl-dealer-overview">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <h1>{{ $site->operating_name }}</h1>
                @if ($site->reference_code)
                    <span class="dr-site-chip pl-dealer-reference">{{ $site->reference_code }}</span>
                @endif
                @if ($site->facility_classification)
                    <span class="dr-site-chip">
                        {{ $site->facility_classification }}{{ in_array($site->facility_classification, ['1S', '2S', '3S'], true) ? ' Dealership' : '' }}
                    </span>
                @endif
                @if ($location !== '')
                    <span class="dr-site-chip">
                        <x-icons.map-pin width="12" height="12" aria-hidden="true" /> {{ $location }}
                    </span>
                @endif
            </div>
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-2">
                <p class="dr-company-name">{{ $site->company?->legal_name ?: 'Company not recorded' }}</p>
                <p class="flex min-w-0 items-start gap-1.5">
                    <x-icons.map-pin width="14" height="14" class="mt-0.5 shrink-0" aria-hidden="true" />
                    <span>Lease Reference Address: {{ $site->lease_reference_address ?: 'Address not recorded' }}</span>
                </p>
            </div>
        </header>

        @if (session('success'))
            <x-ui.alert variant="success" :title="'Renewal Saved — '.$status['badge']" :dismissible="true" class="dr-alert">
                {{ session('success') }}
            </x-ui.alert>
        @elseif (session('warning'))
            <x-ui.alert variant="warning" title="Attention Needed" :dismissible="true" class="dr-alert">
                {{ session('warning') }}
            </x-ui.alert>
        @endif

        {{-- Equal-Height Two-Column Workspace Fitted to Desktop Viewport --}}
        <div class="dr-grid">
            {{-- Left Panel: Current Document File, Info, and Compact Prerequisites List --}}
            <x-ui.panel :title="'Current '.$renewal['short_title']" class="dr-panel">
                {{-- 4 Essential Info Fields --}}
                <dl class="dr-info-grid">
                    <div class="dr-info-item">
                        <dt>Document Type</dt>
                        <dd>{{ $info['document_type'] }}</dd>
                    </div>

                    <div class="dr-info-item">
                        <dt>Permit Number</dt>
                        <dd>{{ $info['permit_number'] }}</dd>
                    </div>

                    <div class="dr-info-item">
                        <dt>Status</dt>
                        <dd><x-ui.badge :variant="match ($status['state']) { 'expired', 'missing' => 'danger', 'expiring' => 'in-progress', default => 'resolved' }" size="sm">{{ $status['badge'] }}</x-ui.badge></dd>
                    </div>

                    <div class="dr-info-item">
                        <dt>Expiry Date</dt>
                        <dd class="{{ $expiryToneClass }}">{{ $info['expiry_date_label'] }}</dd>
                    </div>
                </dl>

                @if ($file['exists'])
                    <div class="dr-file-card">
                        <div class="dr-doc-thumb" aria-hidden="true">
                            <span class="dr-doc-thumb-tag">{{ $file['extension_badge'] }}</span>
                            <div class="dr-doc-thumb-lines">
                                <span></span>
                                <span></span>
                                <span></span>
                            </div>
                        </div>

                        <div class="dr-file-body">
                            <p class="dr-file-name" title="{{ $file['name'] }}">{{ $file['name'] }}</p>
                            <p class="dr-file-meta">
                                @if ($file['uploaded_label'])
                                    Uploaded {{ $file['uploaded_label'] }}
                                @else
                                    Attached file
                                @endif
                                @if ($file['size_label'])
                                    &middot; {{ $file['size_label'] }}
                                @else
                                    &middot; {{ $file['extension_badge'] }} file
                                @endif
                            </p>
                        </div>

                        <div class="dr-file-actions">
                            <button
                                type="button"
                                class="dd-view-pdf-btn dr-icon-action dr-icon-view"
                                @click="$dispatch('company-document-preview', @js(['title' => $info['document_type'].' — '.$site->operating_name, 'file_name' => $file['name'], 'preview_url' => $file['inline_url'], 'download_url' => $file['download_url']]))"
                                aria-label="View File {{ $file['name'] }}"
                                title="View file"
                            >
                                <x-icons.eye width="18" height="18" stroke-width="2.4" aria-hidden="true" />
                            </button>

                            <a href="{{ $file['download_url'] }}" class="dd-view-pdf-btn dr-icon-action" aria-label="Download {{ $file['name'] }}" title="Download file">
                                <x-icons.download width="18" height="18" stroke-width="2.4" aria-hidden="true" />
                            </a>
                        </div>
                    </div>
                @else
                    <div class="dr-file-card">
                        <div class="dr-doc-thumb" aria-hidden="true">
                            <span class="dr-doc-thumb-tag">NONE</span>
                            <div class="dr-doc-thumb-lines">
                                <span></span>
                                <span></span>
                            </div>
                        </div>
                        <div class="dr-file-body">
                            <p class="dr-file-name">No document file attached yet</p>
                            <p class="dr-file-meta">Use the Renew Document panel to upload your file.</p>
                        </div>
                    </div>
                @endif

                <x-permits-licenses.document-history :title="$renewal['short_title']" class="dr-document-history">
                    <x-slot:count>{{ $renewal['history']->count() }}</x-slot:count>
                    @forelse ($renewal['history'] as $version)
                        @php
                            $available = \App\Services\PermitsLicenses\PermitComplianceStorage::hasFile($version['path']);
                            $expired = $version['expiry'] && $version['expiry']->isPast() && ! $version['expiry']->isToday();
                        @endphp
                        <tr>
                            <td><span class="pl-permit-history-file"><x-icons.file-text width="16" height="16" />
                                @if ($available)
                                    <a href="{{ $version['preview'] }}" title="{{ $version['name'] }}" aria-label="Preview {{ $version['name'] }}"
                                        @click.prevent="$dispatch('company-document-preview', @js(['title' => $renewal['short_title'].' — '.$site->operating_name, 'file_name' => $version['name'], 'preview_url' => $version['preview'], 'download_url' => $version['download']]))">{{ $version['name'] }}</a>
                                @else
                                    <span>{{ $version['name'] }} (file unavailable)</span>
                                @endif
                            </span></td>
                            <td><x-ui.badge :variant="$expired ? 'danger' : 'neutral'" size="sm">{{ $expired ? 'Expired' : 'Superseded' }}</x-ui.badge></td>
                            <td>@if ($version['expiry'])<time datetime="{{ $version['expiry']->toDateString() }}">{{ $version['expiry']->format('M j, Y') }}</time>@else — @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-[var(--ui-ink-muted)]">No previous uploads.</td></tr>
                    @endforelse
                </x-permits-licenses.document-history>

                {{-- Compact Prerequisites List Directly Below Branch & Expiry --}}
                @if ($prerequisites !== [])
                    <div class="dr-prereq-section">
                        <div class="dr-prereq-head">
                            <h3 id="dr-prereq-heading" class="dr-prereq-heading">Prerequisites</h3>
                            <x-ui.badge
                                :variant="$summary['all_ready'] ? 'resolved' : 'in-progress'"
                                size="sm"
                            >
                                {{ $summary['ready'] }} / {{ $summary['total'] }} Ready
                            </x-ui.badge>
                        </div>

                        <ul class="dr-prereq-list" aria-labelledby="dr-prereq-heading">
                            @foreach ($prerequisites as $pre)
                                @php
                                    $badgeVariant = match ($pre['status']) {
                                        'ready' => 'resolved',
                                        'needed' => 'danger',
                                        default => 'pending',
                                    };
                                @endphp
                                <li class="dr-prereq-item {{ $pre['status'] === 'needed' ? 'is-needed' : '' }}">
                                    <span class="dr-prereq-icon is-{{ $pre['status'] }}" aria-hidden="true">
                                        @if ($pre['status'] === 'ready')
                                            <x-icons.check width="12" height="12" stroke-width="3" />
                                        @elseif ($pre['status'] === 'needed')
                                            <x-icons.triangle-alert width="17" height="17" />
                                        @else
                                            <x-icons.file-text width="17" height="17" />
                                        @endif
                                    </span>

                                    <div class="dr-prereq-main">
                                        <span class="dr-prereq-title">{{ $pre['label'] }}</span>
                                        @if ($pre['action_url'])
                                            <a href="{{ $pre['action_url'] }}" class="dr-prereq-link">
                                                {{ $pre['action_label'] }} &rarr;
                                            </a>
                                        @endif
                                    </div>

                                    <x-ui.badge :variant="$badgeVariant" size="sm" class="dr-prereq-badge">
                                        {{ $pre['badge'] }}
                                    </x-ui.badge>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-ui.panel>

            {{-- Right Panel: Renew Document Form with Submit Button at Bottom --}}
            <x-ui.panel :title="'Renew '.$renewal['short_title']" class="dr-panel">
                <form
                    id="renewDocumentForm"
                    method="POST"
                    action="{{ route('permits-licenses.renewals.document.store', ['site' => $site, 'documentType' => $renewal['document_type']]) }}"
                    enctype="multipart/form-data"
                    class="dr-renew-form"
                    x-data="{ fileName: '', submitting: false, expiryDate: @js(old('expiry_date', $renewal['default_new_expiry'])), formatDealerDate(value) { if (!value) return ''; const [year, month, day] = value.split('-').map(Number); return new Intl.DateTimeFormat('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).format(new Date(year, month - 1, day)); } }"
                    @submit="submitting = true"
                >
                    @csrf
                    @unless ($renewal['is_business_permit'])
                        <input type="hidden" name="current_permit_id" value="{{ $renewal['current_permit_id'] }}">
                    @endunless

                    @if ($hasUploadErrors)
                        <x-ui.alert variant="error" title="Please check the details below" :messages="$renewalErrors->all()" class="dr-alert" />
                    @endif

                    @if (! $renewal['can_renew'])
                        <div class="dr-blocker-box" role="alert">
                            <p class="dr-blocker-text">{{ $renewal['renew_blocked_reason'] }}</p>
                            @if ($renewal['renew_blocker_action_url'])
                                <a href="{{ $renewal['renew_blocker_action_url'] }}" class="dr-prereq-link">
                                    {{ $renewal['renew_blocker_action_label'] }} &rarr;
                                </a>
                            @endif
                        </div>
                    @endif

                    <x-ui.field
                        label="New Permit / Document Number (optional)"
                        name="permit_number"
                        for="dr-permit-number"
                        error-bag="renewalUpload"
                    >
                        <x-ui.input
                            id="dr-permit-number"
                            name="permit_number"
                            type="text"
                            :value="old('permit_number')"
                            error-bag="renewalUpload"
                            placeholder="Keep current number"
                            :aria-describedby="$permitNumberError ? 'dr-permit-number-error' : null"
                            :disabled="! $renewal['can_renew']"
                        />
                    </x-ui.field>

                    @if ($renewal['requires_expiry_date'])
                        <x-ui.field
                            label="New Expiry Date"
                            name="expiry_date"
                            for="dr-expiry-date"
                            :required="true"
                            error-bag="renewalUpload"
                        >
                            <x-ui.dnd-date-input
                                id="dr-expiry-date"
                                name="expiry_date"
                                model="expiryDate"
                                :value="old('expiry_date', $renewal['default_new_expiry'])"
                                error-bag="renewalUpload"
                                :aria-describedby="$expiryDateError ? 'dr-expiry-date-error' : null"
                                :disabled="! $renewal['can_renew']"
                                required
                            />
                        </x-ui.field>
                    @endif

                    @if ($renewal['is_business_permit'])
                        <div class="ui-field">
                            <label for="dr-expiry-override-confirmed" class="dr-checkbox-row">
                                <input
                                    id="dr-expiry-override-confirmed"
                                    type="checkbox"
                                    name="expiry_override_confirmed"
                                    value="1"
                                    class="dr-checkbox"
                                    @if ($expiryOverrideError)
                                        aria-invalid="true"
                                        aria-describedby="dr-expiry-override-confirmed-error"
                                    @endif
                                    @disabled(! $renewal['can_renew'])
                                    @checked(old('expiry_override_confirmed'))
                                >
                                <span>The expiry date printed on this permit is not December 31, and I confirm that printed date is correct. Receipt and CTC are recorded separately after issuance.</span>
                            </label>
                            @if ($expiryOverrideError)
                                <p id="dr-expiry-override-confirmed-error" class="ui-field-error" role="alert">{{ $expiryOverrideError }}</p>
                            @endif
                        </div>
                    @endif

                    @if ($renewal['is_dti'])
                        <x-ui.field label="DTI Star Rating" name="dti_star_rating" for="dr-dti-rating" error-bag="renewalUpload">
                            <x-ui.select id="dr-dti-rating" name="dti_star_rating" error-bag="renewalUpload">
                                <option value="">Rating not recorded</option>
                                @foreach (range(1, 5) as $stars)
                                    <option value="{{ $stars }}" @selected((string) old('dti_star_rating', $renewal['dti_star_rating']) === (string) $stars)>
                                        {{ $stars }}-Star
                                    </option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                    @endif

                    @if ($renewal['is_pco'])
                        <x-ui.field
                            label="Pollution Control Officer (PCO) Name"
                            name="pco_name"
                            for="dr-pco-name"
                            :required="true"
                            error-bag="renewalUpload"
                        >
                            <x-ui.input
                                id="dr-pco-name"
                                name="pco_name"
                                type="text"
                                :value="old('pco_name')"
                                error-bag="renewalUpload"
                                :aria-describedby="$pcoNameError ? 'dr-pco-name-error' : null"
                                :disabled="! $renewal['can_renew']"
                                required
                            />
                        </x-ui.field>

                        <div class="ui-field">
                            <label for="dr-pco-covered-site-confirmed" class="dr-checkbox-row">
                                <input
                                    id="dr-pco-covered-site-confirmed"
                                    type="checkbox"
                                    name="pco_covered_site_confirmed"
                                    value="1"
                                    class="dr-checkbox"
                                    @if ($pcoSiteError)
                                        aria-invalid="true"
                                        aria-describedby="dr-pco-covered-site-confirmed-error"
                                    @endif
                                    @disabled(! $renewal['can_renew'])
                                    @checked(old('pco_covered_site_confirmed'))
                                >
                                <span>I confirm this PCO accreditation covers {{ $site->operating_name }}.</span>
                            </label>
                            @if ($pcoSiteError)
                                <p id="dr-pco-covered-site-confirmed-error" class="ui-field-error" role="alert">{{ $pcoSiteError }}</p>
                            @endif
                        </div>
                    @endif

                    <div class="ui-field">
                        <span id="dr-permit-file-label" class="ui-field-label">
                            <span>Upload New File</span>
                            <span class="ui-field-required" aria-hidden="true">*</span>
                            <span class="sr-only">(Required)</span>
                        </span>

                        <label
                            for="dr-permit-file"
                            class="dr-upload-box {{ ! $renewal['can_renew'] ? 'is-disabled' : '' }} {{ $permitFileError ? 'is-invalid' : '' }}"
                            :class="{ 'has-file': Boolean(fileName) }"
                        >
                            <input
                                id="dr-permit-file"
                                name="permit_file"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                aria-labelledby="dr-permit-file-label dr-permit-file-title"
                                aria-describedby="dr-permit-file-hint{{ $permitFileError ? ' dr-permit-file-error' : '' }}"
                                @if ($permitFileError) aria-invalid="true" @endif
                                @disabled(! $renewal['can_renew'])
                                required
                                @change="fileName = $event.target.files?.[0]?.name || ''"
                            >
                            <span class="dr-upload-icon" aria-hidden="true">
                                <x-icons.upload width="20" height="20" x-show="!fileName" />
                                <x-icons.circle-check width="20" height="20" x-show="Boolean(fileName)" x-cloak />
                            </span>
                            <span
                                id="dr-permit-file-title"
                                class="dr-upload-title"
                                x-text="fileName ? fileName : 'Click here to choose your renewed file'"
                            ></span>
                            <span id="dr-permit-file-hint" class="dr-upload-sub">PDF, JPG, or PNG (up to 10 MB)</span>
                        </label>

                        @if ($permitFileError)
                            <p id="dr-permit-file-error" class="ui-field-error" role="alert">{{ $permitFileError }}</p>
                        @endif
                    </div>

                    {{-- Primary Renew Document Button at Bottom of Panel --}}
                    <div class="dr-action-area">
                        @if ($renewal['can_renew'])
                            <x-ui.button
                                type="submit"
                                variant="primary"
                                size="lg"
                                :block="true"
                                class="dr-action-btn"
                                x-bind:disabled="submitting"
                            >
                                <x-slot:icon><x-icons.upload width="17" height="17" /></x-slot:icon>
                                <span x-text="submitting ? 'Saving…' : 'Renew Document'">Renew Document</span>
                            </x-ui.button>
                        @else
                            <x-ui.button
                                type="button"
                                variant="primary"
                                size="lg"
                                :block="true"
                                class="dr-action-btn"
                                disabled
                            >
                                <x-slot:icon><x-icons.upload width="17" height="17" /></x-slot:icon>
                                Renew Document
                            </x-ui.button>
                        @endif
                    </div>
                </form>
            </x-ui.panel>
        </div>
    </div>

    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
