@php
    $site = $renewal['site'];
    $status = $renewal['status'];
    $file = $renewal['current_file'];
    $info = $renewal['info'];
    $prerequisites = $renewal['prerequisites'];
    $summary = $renewal['prerequisites_summary'];
    $hasUploadErrors = $errors->renewalUpload->any();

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
            <h1>{{ $site->operating_name }}</h1>
            <p>{{ $site->company?->legal_name ?: 'Company not recorded' }}</p>
            <p>{{ $site->lease_reference_address ?: 'Address not recorded' }}</p>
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
            <x-ui.alert :variant="$alertVariant" :title="$status['badge']" class="dr-alert">
                {{ $status['message'] }}
            </x-ui.alert>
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
                            >
                                <x-icons.eye width="15" height="15" aria-hidden="true" />
                                <span>View File</span>
                            </button>

                            <x-ui.button :href="$file['download_url']" variant="secondary" size="sm">
                                <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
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
                            <h3 class="dr-prereq-heading">Prerequisites</h3>
                            <x-ui.badge
                                :variant="$summary['all_ready'] ? 'resolved' : 'in-progress'"
                                size="sm"
                            >
                                {{ $summary['ready'] }} / {{ $summary['total'] }} Ready
                            </x-ui.badge>
                        </div>

                        <ul class="dr-prereq-list" aria-label="Document prerequisites">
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
                                            <x-icons.circle-check width="15" height="15" />
                                        @elseif ($pre['status'] === 'needed')
                                            <x-icons.triangle-alert width="15" height="15" />
                                        @else
                                            <x-icons.file-text width="15" height="15" />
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
                        <x-ui.alert variant="error" title="Please check the details below" :messages="$errors->renewalUpload->all()" class="dr-alert" />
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
                                :disabled="! $renewal['can_renew']"
                                required
                            />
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
                                :disabled="! $renewal['can_renew']"
                                required
                            />
                        </x-ui.field>

                        <label class="flex items-start gap-2 text-xs text-[var(--ui-ink)]">
                            <input
                                type="checkbox"
                                name="pco_covered_site_confirmed"
                                value="1"
                                class="mt-0.5"
                                @disabled(! $renewal['can_renew'])
                                @checked(old('pco_covered_site_confirmed'))
                            >
                            <span>I confirm this PCO accreditation covers {{ $site->operating_name }}.</span>
                        </label>
                    @endif

                    <x-ui.field
                        label="Upload New Document File"
                        name="permit_file"
                        for="dr-permit-file"
                        :required="true"
                        error-bag="renewalUpload"
                    >
                        <label
                            for="dr-permit-file"
                            class="dr-upload-box {{ ! $renewal['can_renew'] ? 'is-disabled' : '' }}"
                            :class="{ 'has-file': Boolean(fileName) }"
                        >
                            <input
                                id="dr-permit-file"
                                name="permit_file"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                @disabled(! $renewal['can_renew'])
                                required
                                @change="fileName = $event.target.files?.[0]?.name || ''"
                            >
                            <span aria-hidden="true">
                                <x-icons.upload width="19" height="19" x-show="!fileName" />
                                <x-icons.circle-check width="19" height="19" x-show="Boolean(fileName)" x-cloak />
                            </span>
                            <span
                                class="dr-upload-title"
                                x-text="fileName ? fileName : 'Click here to choose your renewed file'"
                            ></span>
                            <span class="dr-upload-sub">PDF, JPG, or PNG (up to 10 MB)</span>
                        </label>
                    </x-ui.field>

                    {{-- Primary Renew Document Button at Bottom of Panel --}}
                    <div class="dr-action-area">
                        @if ($renewal['can_renew'])
                            <x-ui.button
                                type="submit"
                                variant="primary"
                                size="md"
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
                                size="md"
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
