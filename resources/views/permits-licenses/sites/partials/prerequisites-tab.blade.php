{{-- TODO(unused): Not referenced by any view or controller --}}
<x-ui.panel
    title="Business Permit Green Prerequisites (12 Items)"
    subtitle="Every applicable green item must be valid and address-verified, and permitted exceptions must be explicitly marked Not Applicable with a recorded reason before starting a Business Permit application."
>
    <x-slot:icon><x-icons.clipboard-check width="17" height="17" /></x-slot:icon>

    <div class="divide-y divide-[var(--ui-divider)]">
        @foreach ($evaluation['items'] as $key => $item)
            @php
                /** @var \App\Models\SitePermit|null $permit */
                $permit = $item['permit'];
                $isDndType = in_array($key, \App\Models\SitePermit::DND_HANDOFF_TYPES, true);
                $canUploadThis = ! $isDndType || $canManageBaseline;
                $versions = $permitHistory->get($key, collect());

                $statusBadge = match ($item['status']) {
                    'valid' => ['variant' => 'resolved', 'label' => 'Valid'],
                    'not_applicable' => ['variant' => 'neutral', 'label' => 'Not Applicable'],
                    'expired' => ['variant' => 'danger', 'label' => 'Expired'],
                    'address_pending' => ['variant' => 'danger', 'label' => 'Pending Address Review'],
                    'missing' => ['variant' => 'in-progress', 'label' => 'Missing'],
                    'incomplete' => ['variant' => 'in-progress', 'label' => 'Incomplete'],
                    default => ['variant' => 'pending', 'label' => 'Undecided'],
                };
            @endphp

            <div class="py-4 first:pt-0 last:pb-0 grid gap-3" id="prereq-{{ $key }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-bold text-[var(--ui-ink-strong)]">{{ $item['label'] }}</h3>
                            <x-ui.badge :variant="$statusBadge['variant']" size="sm" :dot="true">{{ $statusBadge['label'] }}</x-ui.badge>
                            <x-ui.badge variant="info" size="sm">{{ $item['source'] }}</x-ui.badge>
                            @if ($item['expiring_soon'])
                                <x-ui.badge variant="in-progress" size="sm">Expiring Soon</x-ui.badge>
                            @endif
                        </div>

                        @if ($item['blocking_reason'] !== '')
                            <p class="mt-1 text-xs font-medium text-[var(--ui-crimson-600)]">{{ $item['blocking_reason'] }}</p>
                        @endif

                        @if ($item['status'] === 'not_applicable' && filled($item['not_applicable_reason']))
                            <p class="mt-1 text-xs text-[var(--ui-ink-muted)]">
                                <strong>Reason:</strong> {{ $item['not_applicable_reason'] }}
                                @if (! $item['is_auto_resolved'] && $item['decision']?->decider)
                                    — recorded by {{ $item['decision']->decider->name }}
                                @endif
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($permit)
                            <x-ui.button :href="route('permits-licenses.sites.permits.download', [$site, $permit])" variant="secondary" size="sm">
                                <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
                                Download v{{ $permit->version_number }}
                            </x-ui.button>
                        @endif

                        @if ($canUploadThis && ! $item['is_auto_resolved'])
                            <x-ui.button type="button" variant="{{ $permit ? 'secondary' : 'primary' }}" size="sm" @click="openUpload('{{ $key }}')">
                                <x-slot:icon><x-icons.upload width="14" height="14" /></x-slot:icon>
                                {{ $permit ? 'Upload Replacement' : 'Upload' }}
                            </x-ui.button>
                        @elseif ($isDndType && ! $canManageBaseline)
                            <span class="text-xs text-[var(--ui-ink-subtle)]">Supplied by DND</span>
                        @endif
                    </div>
                </div>

                {{-- Current Permit Metadata & Address Verification --}}
                @if ($permit)
                    <div class="rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] p-3 text-xs grid gap-2">
                        <div class="flex flex-wrap gap-x-5 gap-y-1 text-[var(--ui-ink)]">
                            <span><strong>Number:</strong> {{ $permit->permit_number ?: '—' }}</span>
                            <span><strong>Issued:</strong> {{ $permit->issued_date?->format('F j, Y') ?? '—' }}</span>
                            <span><strong>Expiry:</strong> {{ $permit->expiry_date?->format('F j, Y') ?? 'No expiry' }}</span>
                            @if ($key === \App\Models\SitePermit::TYPE_DTI_PERMIT)
                                <span><strong>Star Rating:</strong> {{ $permit->dti_star_rating ? $permit->dti_star_rating.'-Star' : 'Rating needed' }}</span>
                            @endif
                            @if ($key === \App\Models\SitePermit::TYPE_PCO_DENR_ACCREDITATION)
                                <span><strong>PCO:</strong> {{ $permit->pco_name ?: 'Not set' }} ({{ $permit->pco_covered_site_confirmed ? 'Site Confirmed' : 'Site Unconfirmed' }})</span>
                            @endif
                            <span><strong>File:</strong> {{ $permit->original_file_name }}</span>
                        </div>

                        @if ($permit->requiresAddressCheck())
                            <div class="border-t border-[var(--ui-divider)] pt-2 flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @php
                                            $addrBadge = match ($permit->address_check_status) {
                                                \App\Models\SitePermit::ADDRESS_MATCHED => ['variant' => 'resolved', 'label' => 'Address Matched'],
                                                \App\Models\SitePermit::ADDRESS_SPACING_NOTICE => ['variant' => 'info', 'label' => 'Spacing Notice (Nonblocking)'],
                                                \App\Models\SitePermit::ADDRESS_POSTAL_CODE_WARNING => ['variant' => 'in-progress', 'label' => 'Postal Code Warning (Nonblocking)'],
                                                \App\Models\SitePermit::ADDRESS_CONFIRMED_SAME_SITE => ['variant' => 'resolved', 'label' => 'Same Site Confirmed'],
                                                default => ['variant' => 'danger', 'label' => 'Material Address Discrepancy — Pending'],
                                            };
                                        @endphp
                                        <x-ui.badge :variant="$addrBadge['variant']" size="sm">{{ $addrBadge['label'] }}</x-ui.badge>
                                        <span class="text-[var(--ui-ink-muted)]">{{ $permit->address_check_message }}</span>
                                    </div>
                                    <p class="mt-1 text-[var(--ui-ink-muted)]">
                                        <strong>Printed on permit:</strong> {{ $permit->printed_address }}
                                    </p>
                                    @if ($permit->address_check_status === \App\Models\SitePermit::ADDRESS_CONFIRMED_SAME_SITE)
                                        <p class="mt-1 text-[var(--ui-ink)]">
                                            <strong>Same-site review:</strong> {{ $permit->address_review_reason }}
                                            ({{ $permit->addressReviewer?->name ?? 'Reviewer' }} · {{ $permit->address_reviewed_at?->timezone('Asia/Manila')->format('F j, Y g:i A') }})
                                        </p>
                                    @endif
                                </div>

                                @if ($permit->address_check_status === \App\Models\SitePermit::ADDRESS_MATERIAL_MISMATCH)
                                    <x-ui.button
                                        type="button"
                                        variant="primary"
                                        size="sm"
                                        @click="openConfirmAddress(@js(route('permits-licenses.sites.permits.confirm-address', [$site, $permit])), @js($item['label']), @js($permit->printed_address))"
                                    >
                                        Confirm Same Site
                                    </x-ui.button>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Explicit Applicability Decision Form (for local / conditional prerequisites) --}}
                @if ($item['can_decide'])
                    <form
                        method="POST"
                        action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $key]) }}"
                        class="flex flex-wrap items-end gap-2 rounded-lg border border-dashed border-[var(--ui-border-strong)] bg-white p-2.5"
                        x-data="{ choice: @js($item['applicability'] === 'undecided' ? '' : $item['applicability']) }"
                    >
                        @csrf
                        @method('PUT')

                        <div class="w-48">
                            <label for="app-{{ $key }}" class="block text-[11px] font-bold text-[var(--ui-ink-muted)]">BP Applicability</label>
                            <select
                                id="app-{{ $key }}"
                                name="applicability"
                                x-model="choice"
                                required
                                class="ui-select mt-0.5 !min-h-[34px] !py-1 text-xs"
                            >
                                <option value="" disabled>Select applicability</option>
                                <option value="applicable">Applicable</option>
                                @if ($item['can_mark_na'])
                                    <option value="not_applicable">Not Applicable (Exception)</option>
                                @endif
                            </select>
                        </div>

                        <div class="min-w-[220px] flex-1" x-show="choice === 'not_applicable'" x-cloak>
                            <label for="reason-{{ $key }}" class="block text-[11px] font-bold text-[var(--ui-ink-muted)]">Not Applicable Reason (Required)</label>
                            <input
                                id="reason-{{ $key }}"
                                type="text"
                                name="not_applicable_reason"
                                value="{{ $item['not_applicable_reason'] }}"
                                :required="choice === 'not_applicable'"
                                placeholder="Record local LGU exception or operational reason"
                                class="ui-input mt-0.5 !min-h-[34px] !py-1 text-xs"
                            >
                        </div>

                        <x-ui.button type="submit" variant="secondary" size="sm">Save Decision</x-ui.button>
                    </form>
                @endif

                @if ($versions->count() > 1)
                    <details class="text-xs text-[var(--ui-ink-muted)]">
                        <summary class="cursor-pointer font-semibold text-[var(--ui-cobalt-600)]">Previous Versions ({{ $versions->count() - 1 }})</summary>
                        <ul class="mt-1.5 space-y-1">
                            @foreach ($versions->where('is_current', false) as $oldVer)
                                <li class="flex items-center justify-between gap-2 rounded bg-[var(--ui-surface-subtle)] px-2.5 py-1">
                                    <span>v{{ $oldVer->version_number }} · {{ $oldVer->permit_number ?: 'No number' }} · {{ $oldVer->original_file_name }} (Expiry: {{ $oldVer->expiry_date?->format('F j, Y') ?? 'None' }})</span>
                                    <a class="font-semibold text-[var(--ui-cobalt-600)] hover:underline" href="{{ route('permits-licenses.sites.permits.download', [$site, $oldVer]) }}">Download</a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
</x-ui.panel>
