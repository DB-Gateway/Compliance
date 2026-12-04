@php
    $byKey = collect($businessPrerequisites)->keyBy('key');
    $sectionsById = collect($permitSections)->keyBy('id');
    $dndRequirements = $byKey->only($dndHandoffTypes);
    $recordingLocked = ! $evaluation['ready_for_business_permit'] && $recordedBusinessPermitStatus !== 'issued';
    $dndDone = $dndRequirements->where('eval.passes_gate', true)->count();
    $cards = collect($permitSteps)->prepend([
        'id' => 'dnd-requirements',
        'title' => 'Requirements from DND',
        'status' => $dndDone === $dndRequirements->count() ? 'completed' : ($dndDone ? 'incomplete' : 'pending'),
    ]);
    $percent = $evaluation['total_count'] ? round(100 * $evaluation['resolved_count'] / $evaluation['total_count']) : 0;
@endphp

<aside id="permits-lifecycle-rail" class="pl-lifecycle-rail" aria-labelledby="permit-checklist-title">
    <div class="pl-lifecycle-head">
        <h2 id="permit-checklist-title" class="pl-lifecycle-title">Business Permit checklist</h2>
        <div class="pl-lifecycle-sub">
            <span>{{ $evaluation['resolved_count'] }} of {{ $evaluation['total_count'] }} prerequisites ready</span>
            <strong>{{ $percent }}%</strong>
        </div>
        <div class="pl-lifecycle-bar" role="progressbar" aria-label="Business Permit prerequisites ready" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
            <div class="pl-lifecycle-bar-fill {{ $evaluation['ready_for_business_permit'] ? 'is-complete' : '' }}" style="width: {{ $percent }}%"></div>
        </div>
    </div>

    <ul class="pl-lifecycle-list">
        @foreach ($cards as $card)
            @php
                $id = $card['id'];
                $title = $id === 'business-permit' ? 'Business Permit' : $card['title'];
                $items = collect($sectionsById->get($id)['items'] ?? []);
                $isLocked = $id === 'business-permit' && $recordingLocked;
                $cgliKey = $id === 'insurance' ? \App\Models\SitePermit::TYPE_CGLI_INSURANCE : null;
                $cgli = $cgliKey ? $evaluation['dti_renewal']['cgli'] : null;
                if ($cgliKey) {
                    $items = $items->where('key', $cgliKey);
                }
                $singleItem = $items->count() === 1 ? $items->first() : null;
                $singleDocument = $singleItem ? $byKey->get($singleItem['key']) : null;
                $showItems = ! $cgli || (($singleItem['status'] ?? null) === 'valid' && $singleItem['has_stored_file']);
                $headerDecision = $cgli && $cgli['required']
                    ? ['key' => $cgliKey, 'label' => \App\Models\SitePermit::TYPES[$cgliKey], 'is_not_applicable' => $cgli['optional']]
                    : (($singleDocument['eval']['can_decide'] ?? false) && $singleDocument['eval']['can_mark_na'] ? $singleDocument : null);
                $nodeStatus = match (true) {
                    $isLocked => 'locked',
                    $cgli !== null => match ($cgli['status']) {
                        'not_applicable' => 'optional',
                        'valid' => 'completed',
                        'missing' => 'not-started',
                        default => 'pending',
                    },
                    $card['optional'] ?? false => 'optional',
                    $card['status'] === 'completed' => 'completed',
                    $id === 'business-permit' => $recordedBusinessPermitStatus === 'not-started' ? 'not-started' : 'pending',
                    $card['status'] === 'incomplete' => 'pending',
                    default => 'not-started',
                };
            @endphp
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $id }}"
                @if ($headerDecision) id="rail-decision-{{ $id }}" data-section="{{ $id }}" @endif
                x-data="{ get nodeStatus() { return this.checklistStatus(@js($nodeStatus), @js($id), @js($cgliKey)) } }">
                <span class="pl-lifecycle-node is-{{ $nodeStatus }}"
                    :class="{ 'is-not-started': nodeStatus === 'not-started', 'is-pending': nodeStatus === 'pending' }" aria-hidden="true">
                    @if ($isLocked)
                        <x-icons.lock-keyhole width="15" height="15" data-bp-locked-node />
                    @elseif ($nodeStatus === 'completed')
                        <x-icons.check width="15" height="15" />
                    @elseif ($nodeStatus === 'optional')
                        <x-icons.circle-minus width="15" height="15" />
                    @else
                        <span x-show="nodeStatus === 'pending'" @if ($nodeStatus === 'not-started') x-cloak @endif>
                            <x-icons.clock width="15" height="15" />
                        </span>
                    @endif
                </span>
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeLifecycleStep === '{{ $id }}' }">
                    @if ($id === 'dnd-requirements')
                        <h3 class="pl-lifecycle-step-title">{{ $title }}</h3>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="pl-lifecycle-card-trigger min-w-0 flex-1" @click="focusLifecycleStep('{{ $id }}', '{{ $card['anchor'] }}')">
                                <span class="pl-lifecycle-step-title">{{ $title }}</span>
                            </button>
                            @if ($headerDecision)
                                @include('permits-licenses.sites.partials.checklist-decision', [
                                    'doc' => $headerDecision,
                                    'optional' => $headerDecision['is_not_applicable'],
                                    'decisionReturnSection' => $id,
                                ])
                            @endif
                        </div>
                    @endif
                    @if ($id === 'business-permit')
                        <span class="inline-flex items-center gap-1.5 text-xs text-[var(--ui-ink-muted)]">
                            @if ($isLocked)
                                <x-icons.lock-keyhole width="13" height="13" aria-hidden="true" data-bp-locked-card />
                                Locked
                            @elseif ($businessPermitPackage?->isIssued())
                                Issued
                            @else
                                <span x-text="nodeStatus === 'pending' ? 'Pending' : 'Not Started'">{{ $nodeStatus === 'pending' ? 'Pending' : 'Not Started' }}</span>
                            @endif
                        </span>
                        @if ($recordedBusinessPermitStatus === 'issued' && $card['documents'])
                            <ul>
                                @foreach ($card['documents'] as $key => $file)
                                    <li id="rail-doc-business-permit-{{ $key }}">
                                        @include('permits-licenses.sites.partials.checklist-file-row', ['doc' => $file + ['label' => $file['title']]])
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @elseif ($id === 'dnd-requirements')
                        <ul class="pl-rail-dnd-documents">
                            @foreach ($dndRequirements as $doc)
                                <li id="rail-doc-{{ $doc['key'] }}" data-section="{{ $doc['section'] }}" class="pl-checklist-row">
                                    @if ($doc['eval']['can_decide'] && $doc['eval']['can_mark_na'])
                                        @include('permits-licenses.sites.partials.checklist-document-label')
                                        @include('permits-licenses.sites.partials.checklist-decision', ['optional' => $doc['is_not_applicable']])
                                        @if ($doc['preview_url'] || $doc['download_url'])
                                            <div class="w-full">
                                                @include('permits-licenses.sites.partials.checklist-file-row')
                                            </div>
                                        @endif
                                    @else
                                        @include('permits-licenses.sites.partials.checklist-document-label', ['previewName' => true])
                                        @include('permits-licenses.sites.partials.checklist-download')
                                    @endif
                                    @if ($canManageBaseline && ! $doc['eval']['is_auto_resolved'])
                                        <div class="w-full pl-5">
                                            <x-ui.button type="button" variant="secondary" size="sm" @click="openUpload('{{ $doc['key'] }}')"
                                                aria-label="{{ $doc['permit'] ? 'Replace' : 'Upload' }} {{ $doc['label'] }}">
                                                <x-slot:icon><x-icons.upload width="13" height="13" /></x-slot:icon>
                                                {{ $doc['permit'] ? 'Replace' : 'Upload' }}
                                            </x-ui.button>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($showItems && $items->isNotEmpty())
                        <ul class="grid gap-1">
                            @foreach ($items as $item)
                                @php
                                    $doc = $byKey->get($item['key']);
                                    $optional = $doc['is_not_applicable'] ?? false;
                                    $canToggle = $items->count() > 1 && $doc && $doc['eval']['can_decide'] && $doc['eval']['can_mark_na'];
                                    $hasCompletedFile = $item['status'] === 'valid' && $item['has_stored_file'];
                                @endphp
                                @continue($item['status'] === 'valid' && ! $hasCompletedFile && $items->count() === 1)
                                <li id="rail-doc-{{ $item['key'] }}" data-section="{{ $doc['section'] ?? $id }}" class="grid min-w-0 gap-1 text-xs">
                                    @if ($items->count() > 1)
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="min-w-0 flex-1">{{ $item['document'] }}</span>
                                            @if ($canToggle)
                                                @include('permits-licenses.sites.partials.checklist-decision', ['decisionReturnSection' => $id])
                                            @endif
                                        </div>
                                    @endif
                                    @if ($hasCompletedFile)
                                        @include('permits-licenses.sites.partials.checklist-file-row', [
                                            'doc' => $item + ['label' => $item['document']],
                                            'showCompleteIcon' => ! in_array($id, ['sanitary', 'dti', 'bfp', 'insurance', 'bir', 'denr'], true),
                                        ])
                                    @elseif (in_array($item['status'], ['missing', 'undecided', 'pending'], true))
                                        <span class="text-[var(--ui-ink-muted)]"
                                            x-text="checklistStatus('not-started', @js($id), @js($item['key'])) === 'pending' ? 'Pending' : 'Not Started'">Not Started</span>
                                    @elseif ($item['status'] !== 'valid')
                                        <span class="text-[var(--ui-ink-muted)]">{{ match ($item['status']) {
                                            'not_applicable' => 'Optional', 'expired' => 'Expired',
                                            'locked' => 'Locked', 'address_pending' => 'Address review',
                                            'rating_needed' => 'Rating needed', default => 'Pending',
                                        } }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</aside>
