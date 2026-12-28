@php
    $site = $renewal['site'];
    $dealerClosed = config('compliance.features.dealer_operational_status') && $site->isDealerClosed();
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
        <span class="gateway-topbar-title">Permits Directory</span>
    </x-slot:topbar-header>

    <div class="dr-page" x-data="{}">
        @if ($dealerClosed)
            <div class="ui-alert ui-alert-warning" role="status"><div class="ui-alert-content">Dealer closed. Permit work and requests are paused; existing records remain available.</div></div>
        @endif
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
                @if (filled($site->region))
                    <span class="dr-site-chip">
                        <x-icons.map-pin width="12" height="12" aria-hidden="true" /> {{ $site->region }}
                    </span>
                @endif
            </div>
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-2">
                <p class="dr-company-name">{{ $site->company?->legal_name ?: 'Company not recorded' }}</p>
                <p class="flex min-w-0 items-start gap-1.5">
                    <x-icons.map-pin width="14" height="14" class="mt-0.5 shrink-0" aria-hidden="true" />
                    <span>{{ $site->lease_reference_address ?: 'Address not recorded' }}</span>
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
                        <dt>Remaining Validity</dt>
                        <dd class="{{ $expiryToneClass }}">{{ $info['remaining_validity'] }}</dd>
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
                                @click="$dispatch('company-document-preview', @js(['title' => $info['document_type'].' — '.$site->operating_name, 'file_name' => $file['name'], 'size_label' => $file['size_label'], 'preview_url' => $file['inline_url'], 'download_url' => $file['download_url']]))"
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
                            $isArchived = $version['archived'] ?? false;
                            $available = $version['available'] ?? \App\Services\PermitsLicenses\PermitComplianceStorage::hasFile($version['path']);
                            $expiry = $version['validity_date'] ?? $version['expiry'] ?? null;
                            $expired = $expiry && $expiry->isPast() && ! $expiry->isToday();
                            $previewTitle = $isArchived
                                ? $renewal['short_title'].' ('.$version['document_year'].') — '.$site->operating_name
                                : $renewal['short_title'].' — '.$site->operating_name;
                        @endphp
                        <tr>
                            <td><span class="pl-permit-history-file"><x-icons.file-text width="16" height="16" />
                                @if ($available)
                                    <a href="{{ $version['preview'] }}" title="{{ $version['name'] }}" aria-label="Preview {{ $version['name'] }}"
                                        @click.prevent="$dispatch('company-document-preview', @js(['title' => $previewTitle, 'file_name' => $version['name'], 'reference_number' => $version['reference_number'] ?? null, 'size_label' => $version['size_label'] ?? null, 'preview_url' => $version['preview'], 'download_url' => $version['download']]))">{{ $version['name'] }}</a>
                                @else
                                    <span>{{ $version['name'] }} (file unavailable)</span>
                                @endif
                            </span></td>
                            <td>
                                @if ($isArchived)
                                    <x-ui.badge variant="neutral" size="sm">Archived {{ $version['document_year'] }}</x-ui.badge>
                                @else
                                    <x-ui.badge :variant="$expired ? 'danger' : 'neutral'" size="sm">{{ $expired ? 'Expired' : 'Superseded' }}</x-ui.badge>
                                @endif
                            </td>
                            <td>@if ($expiry)<time datetime="{{ $expiry->toDateString() }}" @class(['font-medium text-[var(--ui-status-danger)]' => $expired])>{{ $expiry->format('M j, Y') }}</time>@else — @endif</td>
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
                @if ($dealerClosed)
                    <p class="ui-field-hint">Reopen the dealer to renew this document.</p>
                @else
                <form
                    id="renewDocumentForm"
                    method="POST"
                    action="{{ route('permits-licenses.renewals.document.store', ['site' => $site, 'documentType' => $renewal['document_type']]) }}"
                    enctype="multipart/form-data"
                    class="dr-renew-form"
                    x-data="{ fileName: '', submitting: false, starRating: @js((string) old('dti_star_rating', $renewal['dti_star_rating'] ?? '')), expiryDate: @js(old('expiry_date', $renewal['default_new_expiry'])), formatDealerDate(value) { if (!value) return ''; const [year, month, day] = value.split('-').map(Number); return new Intl.DateTimeFormat('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).format(new Date(year, month - 1, day)); } }"
                    data-document-upload
                    @upload-busy="submitting = $event.detail"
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
                            :value="old('permit_number', $renewal['raw_permit_number'] ?? '')"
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
                                :min="$info['expiry_date_iso'] ?: null"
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
                        <div class="ui-field">
                            <span id="dr-dti-rating-label" class="ui-field-label">DTI Star Rating (1–5)</span>
                            <input type="hidden" name="dti_star_rating" :value="starRating">
                            <div class="pl-dti-stars" role="radiogroup" aria-labelledby="dr-dti-rating-label" aria-describedby="dr-dti-rating-hint" :aria-disabled="@js(! $renewal['can_renew'])">
                                @foreach ([1, 2, 3, 4, 5] as $stars)
                                    <label class="pl-dti-star" :class="{ 'is-selected': Number(starRating) >= {{ $stars }} }" @dblclick.prevent="if (@js($renewal['can_renew'])) starRating = ''" title="{{ $stars }} {{ \Illuminate\Support\Str::plural('star', $stars) }}{{ $stars === 5 ? ' (bond required)' : '' }}">
                                        <input type="radio" class="sr-only" name="dti_star_choice_dr" value="{{ $stars }}" x-model="starRating" @disabled(! $renewal['can_renew']) @keydown.delete.prevent="starRating = ''" @keydown.backspace.prevent="starRating = ''" aria-label="{{ $stars }} {{ \Illuminate\Support\Str::plural('star', $stars) }}{{ $stars === 5 ? ', bond required' : '' }}">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2.7 2.87 5.82 6.42.93-4.65 4.53 1.1 6.4L12 17.36l-5.74 3.02 1.1-6.4L2.7 9.45l6.43-.93L12 2.7Z" /></svg>
                                    </label>
                                @endforeach
                                <span class="sr-only" aria-live="polite" x-text="starRating ? `${starRating} of 5 stars selected` : 'Not yet rated'"></span>
                            </div>
                            <span id="dr-dti-rating-hint" class="sr-only">Double-click a star or press Delete to clear the rating.</span>
                            @if ($renewalErrors->first('dti_star_rating'))
                                <p class="ui-field-error" role="alert">{{ $renewalErrors->first('dti_star_rating') }}</p>
                            @endif
                        </div>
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
                        <div class="dr-upload-actions" x-show="fileName" x-cloak>
                            <button type="button" class="dd-inline-action-link" aria-label="Replace selected file" title="Replace file" @click="document.getElementById('dr-permit-file').click()">
                                <x-icons.refresh-cw width="18" height="18" />
                            </button>
                            <button type="button" class="dd-dropzone-remove" aria-label="Remove selected file" title="Remove file" @click="document.getElementById('dr-permit-file').value = ''; fileName = ''; document.getElementById('dr-permit-file').focus()">
                                <x-icons.trash-2 width="18" height="18" />
                            </button>
                        </div>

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
                @endif
            </x-ui.panel>
        </div>
    </div>

    @include('permits-licenses.corporate-documents.preview')
</x-app-layout>
