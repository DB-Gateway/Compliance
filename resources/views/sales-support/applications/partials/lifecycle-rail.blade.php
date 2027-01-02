@php
    $accKey = \App\Models\LtoDraftItem::ACCREDITATION_KEY;
    $accSaved = $saved->get($accKey);
    $accIssued = (($isRenewal ?? false) && ($completedRenewal ?? false)) || ! empty($accSaved['files']);
    $checklistComplete = collect($sections)->every(
        fn ($section) => collect($section['items'])->every(
            fn ($item) => $item['key'] === 'confirmation'
                ? $saved->has($item['key'])
                : ! empty($saved->get($item['key'])['files'])
        )
    );
    $accreditationInitiallyLocked = ! $checklistComplete && ! $accIssued;
    $includeAccreditationInCount = (bool) ($accreditationStepLast ?? false);
    $placeAccreditationLast = $includeAccreditationInCount || $accreditationInitiallyLocked;
    $steps = $sections;
    if ($showAccreditationStep ?? false) {
        $accreditationStep = ['lto-accreditation' => null];
        $steps = $placeAccreditationLast ? $steps + $accreditationStep : $accreditationStep + $steps;
    }
    $accreditationValidity = $accSaved['validity'] ?? null;
@endphp
<x-ui.lifecycle-rail
    id="lto-lifecycle-rail"
    :title="$railTitle ?? 'LTO Application Checklist'"
    title-id="lto-checklist-title"
    :progress-label="$progressLabel ?? 'LTO application progress'"
    :total="$includeAccreditationInCount ? count($steps) : count($sections)"
    summary-noun="sections ready"
    completed-expr="ready"
    percent-expr="percent"
>
        @foreach ($steps as $id => $section)
        @if ($id === 'lto-accreditation')
            <li class="pl-lifecycle-item" data-lifecycle-step="lto-accreditation">
                <span class="pl-lifecycle-node" aria-hidden="true" :class="{
                    'is-locked': accreditationStatus === 'locked',
                    'is-completed': accreditationStatus === 'issued',
                    'is-incomplete': accreditationStatus === 'pending',
                    'is-not-started': accreditationStatus === 'not-started'
                }">
                    <span x-show="accreditationStatus === 'locked'"><x-icons.lock-keyhole width="15" height="15" data-lto-accreditation-locked-node /></span>
                    <span x-show="accreditationStatus === 'issued'" x-cloak><x-icons.check width="15" height="15" /></span>
                    <span x-show="accreditationStatus === 'pending'" x-cloak><x-icons.clock width="15" height="15" /></span>
                </span>
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeSection === 'lto-accreditation' }">
                    <div class="pl-rail-validity-row">
                        <a class="pl-lifecycle-card-trigger" href="#section-lto-accreditation" @click.prevent="focusSection('lto-accreditation')">
                            <span class="pl-lifecycle-step-title">LTO Accreditation</span>
                        </a>
                        <span class="pl-rail-validity font-semibold">Validity</span>
                    </div>
                    <div class="pl-rail-validity-row pl-rail-document" data-lto-accreditation-validity
                        data-validity-state="{{ $accreditationValidity['state'] ?? 'undated' }}"
                        :data-validity-state="accreditationValidity?.state ?? 'undated'">
                        <span class="inline-flex items-center gap-1.5 text-xs text-[var(--ui-ink-muted)]">
                            <template x-if="accreditationStatus === 'locked'">
                                <span class="inline-flex items-center gap-1.5" data-lto-accreditation-locked-card>
                                    <x-icons.lock-keyhole width="13" height="13" aria-hidden="true" />
                                    Locked
                                </span>
                            </template>
                            <span x-show="accreditationStatus === 'issued'" x-cloak>Issued</span>
                            <span x-show="accreditationStatus === 'pending'" x-cloak>Pending</span>
                            <span x-show="accreditationStatus === 'not-started'" x-cloak>Not Started</span>
                        </span>
                        <time class="pl-rail-validity font-medium tabular-nums"
                            @if ($accreditationValidity['date'] ?? null)
                                datetime="{{ $accreditationValidity['date'] }}" title="{{ $accreditationValidity['date'] }}"
                            @else
                                x-cloak
                            @endif
                            x-show="accreditationValidity?.date" :datetime="accreditationValidity?.date" :title="accreditationValidity?.date">
                            <span class="sr-only" x-show="accreditationValidity?.state === 'expiring'"
                                @unless (($accreditationValidity['state'] ?? null) === 'expiring') x-cloak @endunless>Expiring. </span>
                            <span x-text="accreditationValidity?.label">{{ $accreditationValidity['label'] ?? '' }}</span>
                        </time>
                        <span class="pl-rail-validity" x-show="!accreditationValidity?.date" @if ($accreditationValidity['date'] ?? null) x-cloak @endif>
                            <span class="sr-only">No validity date</span><span aria-hidden="true">—</span>
                        </span>
                    </div>
                </div>
            </li>
            @continue
        @endif
            @php
                $isInventoryStep = $id === 'unsold-units';
                $inventoryComplete = $isInventoryStep && ! empty($saved->get('unsold_units')['files']);
            @endphp
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $id }}">
                @if ($isInventoryStep)
                    <span class="pl-lifecycle-node {{ $inventoryComplete ? 'is-completed' : 'is-not-started' }}" aria-hidden="true">
                        @if ($inventoryComplete)
                            <x-icons.check width="15" height="15" />
                        @endif
                    </span>
                @else
                    <span class="pl-lifecycle-node" aria-hidden="true" :class="{
                        'is-completed': status('{{ $id }}') === 'Completed',
                        'is-incomplete': status('{{ $id }}') === 'In progress' || status('{{ $id }}') === 'Pending',
                        'is-not-started': status('{{ $id }}') === 'Not started'
                    }">
                        <span x-show="status('{{ $id }}') === 'Completed'" x-cloak><x-icons.check width="15" height="15" /></span>
                        <span x-show="status('{{ $id }}') === 'In progress' || status('{{ $id }}') === 'Pending'" x-cloak><x-icons.clock width="15" height="15" /></span>
                    </span>
                @endif
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeSection === '{{ $id }}' }">
                    <div class="pl-rail-validity-row">
                        <a class="pl-lifecycle-card-trigger" href="#section-{{ $id }}" @click.prevent="focusSection('{{ $id }}')">
                            <span class="pl-lifecycle-step-title">{{ $section['title'] }}</span>
                        </a>
                        @if ($id === 'business-permit') <span class="pl-rail-validity font-semibold">Validity</span> @endif
                    </div>
                    @if ($isInventoryStep)
                        <span class="text-xs text-[var(--ui-ink-muted)]">{{ $inventoryComplete ? 'Completed' : 'Not Started' }}</span>
                        <ul class="pl-rail-dnd-documents dd-rail-corporate-docs">
                            <li class="pl-checklist-row" data-inventory-document>
                                <div class="pl-checklist-label">
                                    <span class="inline-grid w-4 shrink-0 place-items-center" aria-hidden="true">
                                        <span class="dd-repo-check {{ $inventoryComplete ? '' : 'is-pending' }}">
                                            @if ($inventoryComplete)
                                                <x-icons.circle-check width="13" height="13" />
                                            @else
                                                <x-icons.clock width="13" height="13" />
                                            @endif
                                        </span>
                                    </span>
                                    <span class="min-w-0 break-words">{{ $section['items'][0]['label'] }}</span>
                                </div>
                                <span class="dd-corporate-doc-status text-xs text-[var(--ui-ink-muted)]">
                                    {{ $inventoryComplete ? 'Completed' : 'Pending' }}
                                </span>
                            </li>
                        </ul>
                    @elseif ($id === 'documents-ids')
                        <span class="text-xs text-[var(--ui-ink-muted)]" x-text="status('{{ $id }}') === 'In progress' ? 'Pending' : (status('{{ $id }}') === 'Not started' ? 'Not Started' : status('{{ $id }}'))">Not Started</span>
                    @elseif ($id === 'business-permit')
                        <div class="pl-rail-validity-row pl-rail-document" data-business-permit-validity data-validity-state="{{ $businessPermitValidity['state'] ?? 'undated' }}">
                            <span class="text-xs text-[var(--ui-ink-muted)]" x-text="status('{{ $id }}') === 'Not started' ? 'Not Started' : status('{{ $id }}')">Not Started</span>
                            @include('permits-licenses.sites.partials.checklist-validity', ['validity' => $businessPermitValidity ?? ['date' => null, 'label' => '—', 'state' => 'undated']])
                        </div>
                    @else
                        <ul class="grid gap-1">
                            @foreach ($section['items'] as $item)
                                <li class="grid min-w-0 gap-1 text-xs">
                                    @if (count($section['items']) > 1)
                                        <span>{{ $item['label'] }}</span>
                                    @endif
                                    <span class="text-[var(--ui-ink-muted)]"
                                        x-text="dirty['{{ $item['key'] }}'] ? 'Pending' : (itemComplete('{{ $item['key'] }}') ? 'Completed' : 'Not Started')">Not Started</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </li>
        @endforeach
</x-ui.lifecycle-rail>
