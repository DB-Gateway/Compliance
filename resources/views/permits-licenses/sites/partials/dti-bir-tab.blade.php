{{-- TODO(unused): Not referenced by any view or controller --}}
@php
    $dtiRenewal = $evaluation['dti_renewal'];
    $siteBir = $evaluation['site_bir'];
    /** @var \App\Models\SitePermit|null $dtiPermit */
    $dtiPermit = $dtiRenewal['dti_permit'];
    /** @var \App\Models\SitePermit|null $cgliPermit */
    $cgliPermit = $dtiRenewal['cgli']['permit'];
    /** @var \App\Models\SitePermit|null $bondPermit */
    $bondPermit = $dtiRenewal['performance_bond']['permit'];
    /** @var \App\Models\SitePermit|null $birPermit */
    $birPermit = $siteBir['permit'];
@endphp

<div class="grid gap-4 lg:grid-cols-2">
    {{-- DTI Renewal & Star Rating Requirements --}}
    <x-ui.panel
        title="DTI Renewal, CGLI Insurance & Performance Bond"
        :subtitle="$dtiRenewal['reason']"
    >
        <x-slot:icon><x-icons.award width="17" height="17" /></x-slot:icon>

        @if (! $dtiRenewal['required'])
            <x-ui.alert variant="info">
                DTI Permit, CGLI Insurance, and Performance Bond are not required because this facility is neither 3S nor equipped with a workshop.
            </x-ui.alert>
        @else
            <div class="grid gap-4">
                {{-- DTI Rating Status --}}
                <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--ui-ink-strong)]">DTI Accreditation &amp; Star Rating</h3>
                            <p class="text-xs text-[var(--ui-ink-muted)]">Expiry defaults to December 31 with a 2-month renewal reminder.</p>
                        </div>
                        @if ($dtiRenewal['rating_needed'])
                            <x-ui.badge variant="danger" size="sm">Rating needed</x-ui.badge>
                        @else
                            <x-ui.badge variant="info" size="sm">{{ $dtiRenewal['star_rating'] }}-Star Rating</x-ui.badge>
                        @endif
                    </div>

                    @if ($dtiPermit)
                        <p class="mt-2 text-xs text-[var(--ui-ink)]">
                            <strong>Permit #:</strong> {{ $dtiPermit->permit_number }} ·
                            <strong>Expiry:</strong> {{ $dtiPermit->expiry_date?->format('F j, Y') ?? 'Not set' }}
                        </p>
                    @endif

                    <div class="mt-3">
                        <x-ui.button type="button" variant="secondary" size="sm" @click="openUpload('{{ \App\Models\SitePermit::TYPE_DTI_PERMIT }}')">
                            {{ $dtiPermit ? 'Update DTI Permit / Star Rating' : 'Upload DTI Permit' }}
                        </x-ui.button>
                    </div>
                </div>

                {{-- CGLI Insurance --}}
                <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--ui-ink-strong)]">CGLI Insurance Policy</h3>
                            <p class="text-xs text-[var(--ui-ink-muted)]">Required for DTI renewal (1-year validity, 2-month prompt).</p>
                        </div>
                        <x-ui.badge :variant="$dtiRenewal['cgli']['status'] === 'valid' ? 'resolved' : ($dtiRenewal['cgli']['status'] === 'expired' ? 'danger' : 'in-progress')" size="sm">
                            {{ ucfirst($dtiRenewal['cgli']['status']) }}
                        </x-ui.badge>
                    </div>

                    @if ($cgliPermit)
                        <p class="mt-2 text-xs text-[var(--ui-ink)]">
                            <strong>Policy #:</strong> {{ $cgliPermit->permit_number }} ·
                            <strong>Expiry:</strong> {{ $cgliPermit->expiry_date?->format('F j, Y') ?? 'Not set' }}
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($cgliPermit)
                            <x-ui.button :href="route('permits-licenses.sites.permits.download', [$site, $cgliPermit])" variant="secondary" size="sm">Download</x-ui.button>
                        @endif
                        <x-ui.button type="button" variant="primary" size="sm" @click="openUpload('{{ \App\Models\SitePermit::TYPE_CGLI_INSURANCE }}')">
                            {{ $cgliPermit ? 'Upload Renewal Policy' : 'Upload CGLI Policy' }}
                        </x-ui.button>
                    </div>
                </div>

                {{-- 5-Star Performance Bond --}}
                <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--ui-ink-strong)]">Performance Bond (5-Star DTI Renewal)</h3>
                            <p class="text-xs text-[var(--ui-ink-muted)]">Outside the green Business Permit prerequisite list. Required for 5-star DTI renewal (1-year validity, 2-month prompt).</p>
                        </div>
                        @php
                            $bondStatus = $dtiRenewal['performance_bond']['status'];
                            $bondBadgeVariant = match ($bondStatus) {
                                'valid' => 'resolved',
                                'not_applicable' => 'neutral',
                                'expired', 'rating_needed' => 'danger',
                                default => 'in-progress',
                            };
                            $bondLabel = match ($bondStatus) {
                                'rating_needed' => 'Rating needed',
                                'not_applicable' => 'Not Required (Under 5 Stars)',
                                default => ucfirst($bondStatus),
                            };
                        @endphp
                        <x-ui.badge :variant="$bondBadgeVariant" size="sm">{{ $bondLabel }}</x-ui.badge>
                    </div>

                    @if ($bondPermit)
                        <p class="mt-2 text-xs text-[var(--ui-ink)]">
                            <strong>Bond Policy #:</strong> {{ $bondPermit->permit_number }} ·
                            <strong>Expiry:</strong> {{ $bondPermit->expiry_date?->format('F j, Y') ?? 'Not set' }}
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($bondPermit)
                            <x-ui.button :href="route('permits-licenses.sites.permits.download', [$site, $bondPermit])" variant="secondary" size="sm">Download</x-ui.button>
                        @endif
                        <x-ui.button type="button" variant="secondary" size="sm" @click="openUpload('{{ \App\Models\SitePermit::TYPE_PERFORMANCE_BOND }}')">
                            {{ $bondPermit ? 'Upload Renewal Bond' : 'Upload Performance Bond' }}
                        </x-ui.button>
                    </div>
                </div>
            </div>
        @endif
    </x-ui.panel>

    {{-- Site-Level BIR OCN / Registration Certificate / TIN --}}
    <x-ui.panel
        title="BIR Registration"
        subtitle="Site-level non-gate record (separate from Corporate VAT Form 2303). OCN has no expiry."
    >
        <x-slot:icon><x-icons.file-text width="17" height="17" /></x-slot:icon>
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" size="sm" @click="openUpload('{{ \App\Models\SitePermit::TYPE_BIR_REGISTRATION_OCN }}')">
                {{ $birPermit ? 'Update BIR Record' : 'Record Site BIR OCN' }}
            </x-ui.button>
        </x-slot:actions>

        @if (! $birPermit)
            <p class="text-sm text-[var(--ui-ink-muted)]">
                No site-level BIR Official Certificate Number (OCN), branch TIN, or registration certificate recorded yet.
            </p>
        @else
            <div class="grid gap-3 text-sm">
                <dl class="grid gap-2 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-bold uppercase text-[var(--ui-ink-subtle)]">BIR OCN</dt>
                        <dd class="mt-0.5 font-semibold text-[var(--ui-ink-strong)]">{{ $birPermit->bir_ocn }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase text-[var(--ui-ink-subtle)]">Site / Branch TIN</dt>
                        <dd class="mt-0.5 font-semibold text-[var(--ui-ink-strong)]">{{ $birPermit->bir_tin }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase text-[var(--ui-ink-subtle)]">Expiry</dt>
                        <dd class="mt-0.5 text-[var(--ui-ink-muted)]">No expiry (per SPEC-001 §4)</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase text-[var(--ui-ink-subtle)]">Registration Certificate</dt>
                        <dd class="mt-0.5">
                            <x-ui.button :href="route('permits-licenses.sites.permits.download', [$site, $birPermit])" variant="secondary" size="sm">
                                Download {{ $birPermit->original_file_name }}
                            </x-ui.button>
                        </dd>
                    </div>
                </dl>

                <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <x-ui.badge :variant="$birPermit->isAddressCleared() ? 'resolved' : 'danger'" size="sm">
                                {{ ucwords(str_replace('_', ' ', $birPermit->address_check_status)) }}
                            </x-ui.badge>
                            <p class="mt-1 text-[var(--ui-ink-muted)]"><strong>Printed Address:</strong> {{ $birPermit->printed_address }}</p>
                            @if ($birPermit->address_check_status === \App\Models\SitePermit::ADDRESS_CONFIRMED_SAME_SITE)
                                <p class="mt-1 text-[var(--ui-ink)]"><strong>Same-site review:</strong> {{ $birPermit->address_review_reason }} ({{ $birPermit->addressReviewer?->name }})</p>
                            @endif
                        </div>

                        @if ($birPermit->address_check_status === \App\Models\SitePermit::ADDRESS_MATERIAL_MISMATCH)
                            <x-ui.button
                                type="button"
                                variant="primary"
                                size="sm"
                                @click="openConfirmAddress(@js(route('permits-licenses.sites.permits.confirm-address', [$site, $birPermit])), 'Site BIR Registration Certificate', @js($birPermit->printed_address))"
                            >
                                Confirm Same Site
                            </x-ui.button>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </x-ui.panel>
</div>
