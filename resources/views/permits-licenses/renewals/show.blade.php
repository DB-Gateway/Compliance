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
    $printedAddressError = $renewalErrors->first('printed_address');
    $expiryOverrideError = $renewalErrors->first('expiry_override_confirmed');
    $pcoNameError = $renewalErrors->first('pco_name');
    $pcoSiteError = $renewalErrors->first('pco_covered_site_confirmed');
    $permitFileError = $renewalErrors->first('permit_file');

    $alertVariant = match ($status['tone']) {
        'danger' => 'error',
        'warning' => 'warning',
        'success' => 'success',
        default => 'info',
    };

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

    <div class="dr-page">
        <header class="dr-overview">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="dr-site-icon" aria-hidden="true"><x-icons.building-2 width="20" height="20" /></span>
                    <div class="min-w-0">
                        <h1>{{ $site->operating_name }}</h1>
                        <p>{{ $site->company?->legal_name ?: 'Company not recorded' }}</p>
                    </div>
                </div>
                <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                    @if ($site->reference_code)
                        <span class="dr-site-chip bg-[var(--ui-navy-900)] font-mono font-bold text-white">
                            <x-icons.tag width="12" height="12" aria-hidden="true" /> {{ $site->reference_code }}
                        </span>
                    @endif
                    @if ($site->facility_classification)
                        <span class="dr-site-chip bg-[var(--ui-cobalt-soft)] text-[var(--ui-cobalt-700)]">
                            {{ $site->facility_classification }}{{ in_array($site->facility_classification, ['1S', '2S', '3S'], true) ? ' Dealership' : '' }}
                        </span>
                    @endif
                    @if ($location !== '')
                        <span class="dr-site-chip bg-[var(--ui-surface-subtle)]">
                            <x-icons.map-pin width="12" height="12" aria-hidden="true" /> {{ $location }}
                        </span>
                    @endif
                </div>
            </div>
            <dl class="dr-site-address">
                <dt><x-icons.map-pin width="14" height="14" aria-hidden="true" /> Lease Reference Address</dt>
                <dd>{{ $site->lease_reference_address ?: 'Address not recorded' }}</dd>
            </dl>
        </header>

        @if (session('success'))
            <x-ui.alert variant="success" :title="'Renewal Saved — '.$status['badge']" :dismissible="true" class="dr-alert">
                {{ session('success') }}
            </x-ui.alert>
        @elseif (session('warning'))
            <x-ui.alert variant="warning" title="Attention Needed" :dismissible="true" class="dr-alert">
                {{ session('warning') }}
            </x-ui.alert>
        @else
            {{-- Existing Gateway Alert Banner for Expired / Expiring Soon / Up to Date --}}
            <div
                class="dr-status-toast"
                x-data="{ visible: true }"
                x-init="{{ $alertVariant === 'error' ? 'setTimeout(() => visible = false, 5000)' : '' }}"
                x-show="visible"
                x-transition:leave="dr-toast-leaving"
                x-transition:leave-end="dr-toast-closed"
            >
                <div class="min-h-0 overflow-hidden">
                    <x-ui.alert :variant="$alertVariant" :title="$status['badge']" class="dr-alert">
                        {{ $status['message'] }}
                    </x-ui.alert>
                </div>
            </div>
        @endif

        {{-- Equal-Height Two-Column Workspace Fitted to Desktop Viewport --}}
        <div class="dr-grid">
            {{-- Left Panel: Current Document File, Info, and Compact Prerequisites List --}}
            <x-ui.panel title="Current Document" class="dr-panel">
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
                            <p class="dr-file-name">{{ $file['name'] }}</p>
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
                                class="dr-btn-view"
                                data-dialog-open="viewCurrentFileDialog"
                                aria-label="View File {{ $file['name'] }}"
                            >
                                <x-icons.eye width="15" height="15" aria-hidden="true" />
                                <span>View File</span>
                            </button>

                            <x-ui.button
                                :href="$file['download_url']"
                                variant="secondary"
                                size="md"
                                class="dr-btn-download"
                                :aria-label="'Download '.$file['name']"
                            >
                                <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                                Download
                            </x-ui.button>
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
                        <dt>Branch</dt>
                        <dd>{{ $info['branch'] }}</dd>
                    </div>

                    <div class="dr-info-item">
                        <dt>Expiry Date</dt>
                        <dd class="{{ $expiryToneClass }}">{{ $info['expiry_date_label'] }}</dd>
                    </div>
                </dl>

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
            <x-ui.panel title="Renew Document" class="dr-panel">
                <form
                    id="renewDocumentForm"
                    method="POST"
                    action="{{ route('permits-licenses.renewals.document.store', ['site' => $site, 'documentType' => $renewal['document_type']]) }}"
                    enctype="multipart/form-data"
                    class="dr-renew-form"
                    x-data="{ fileName: '', submitting: false }"
                    @submit="submitting = true"
                >
                    @csrf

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
                        label="New Permit / Document Number"
                        name="permit_number"
                        for="dr-permit-number"
                        :required="true"
                        error-bag="renewalUpload"
                    >
                        <x-ui.input
                            id="dr-permit-number"
                            name="permit_number"
                            type="text"
                            :value="old('permit_number')"
                            error-bag="renewalUpload"
                            placeholder="e.g. BP-2026-05120"
                            :aria-describedby="$permitNumberError ? 'dr-permit-number-error' : null"
                            :disabled="! $renewal['can_renew']"
                            required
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
                            <x-ui.input
                                id="dr-expiry-date"
                                name="expiry_date"
                                type="date"
                                :value="old('expiry_date', $renewal['default_new_expiry'])"
                                error-bag="renewalUpload"
                                :aria-describedby="$expiryDateError ? 'dr-expiry-date-error' : null"
                                :disabled="! $renewal['can_renew']"
                                required
                            />
                        </x-ui.field>
                    @endif

                    @if ($renewal['requires_address_check'])
                        <x-ui.field
                            label="Address Printed on the Document"
                            name="printed_address"
                            for="dr-printed-address"
                            :required="true"
                            error-bag="renewalUpload"
                        >
                            <x-ui.textarea
                                id="dr-printed-address"
                                name="printed_address"
                                rows="3"
                                error-bag="renewalUpload"
                                :aria-describedby="$printedAddressError ? 'dr-printed-address-error' : null"
                                :disabled="! $renewal['can_renew']"
                                required
                                placeholder="Copy the address exactly as printed on the renewed document"
                            >{{ old('printed_address') }}</x-ui.textarea>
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
                            <span>Upload New Document File</span>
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

    {{-- View Current Document File Dialog --}}
    @if ($file['exists'])
        <x-ui.dialog
            id="viewCurrentFileDialog"
            :title="$file['name']"
            :description="$info['document_type'].' — '.$site->operating_name"
            size="xl"
        >
            <div class="dr-preview-frame-wrap">
                @if ($file['is_image'])
                    <img
                        src="{{ $file['inline_url'] }}"
                        alt="{{ $file['name'] }}"
                        class="dr-image-preview"
                    >
                @else
                    <iframe
                        src="{{ $file['inline_url'] }}"
                        title="{{ $file['name'] }}"
                        class="dr-pdf-frame"
                    ></iframe>
                @endif
            </div>

            <x-slot:footer>
                <x-ui.button :href="$file['inline_url']" target="_blank" rel="noopener" variant="secondary" size="sm">
                    <x-slot:icon><x-icons.external-link width="15" height="15" /></x-slot:icon>
                    Open in New Tab
                </x-ui.button>
                <x-ui.button :href="$file['download_url']" variant="secondary" size="sm">
                    <x-slot:icon><x-icons.download width="15" height="15" /></x-slot:icon>
                    Download
                </x-ui.button>
                <x-ui.button type="button" variant="primary" size="sm" data-dialog-close>
                    Close
                </x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif
</x-app-layout>
