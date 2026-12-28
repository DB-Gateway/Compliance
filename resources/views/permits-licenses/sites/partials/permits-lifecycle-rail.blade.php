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
    if ($recordingLocked) {
        $lockedBpCard = $cards->firstWhere('id', 'business-permit');
        if ($lockedBpCard) {
            $cards = $cards->reject(fn (array $card): bool => $card['id'] === 'business-permit')->push($lockedBpCard)->values();
        }
    }
    $percent = $evaluation['total_count'] ? round(100 * $evaluation['resolved_count'] / $evaluation['total_count']) : 0;
@endphp

<aside id="permits-lifecycle-rail" class="pl-lifecycle-rail" aria-labelledby="permit-checklist-title">
    <div class="pl-lifecycle-head">
        <h2 id="permit-checklist-title" class="pl-lifecycle-title">Compliance checklist</h2>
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
                $title = $card['title'];
                $items = collect($sectionsById->get($id)['items'] ?? []);
                $isLocked = $id === 'business-permit' && $recordingLocked;
                if ($id === 'insurance') {
                    $items = $items->where('key', \App\Models\SitePermit::TYPE_CGLI_INSURANCE);
                }
                $nodeStatus = $lifecycleStatuses[$id] ?? match ($card['status']) {
                    'completed' => 'completed',
                    'incomplete' => 'pending',
                    default => 'not-started',
                };
            @endphp
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $id }}"
                x-data="{ get nodeStatus() { return {{ $lifecycleStatusExpression($id, $nodeStatus) }} } }">
                <span data-lifecycle-status="{{ $nodeStatus }}" :data-lifecycle-status="nodeStatus" class="pl-lifecycle-node is-{{ $nodeStatus === 'issued' ? 'completed' : $nodeStatus }}"
                    :class="{ 'is-not-started': nodeStatus === 'not-started', 'is-pending': nodeStatus === 'pending', 'is-locked': nodeStatus === 'locked' }" aria-hidden="true">
                    @if (in_array($nodeStatus, ['completed', 'issued'], true))
                        <x-icons.check width="15" height="15" />
                    @elseif ($nodeStatus === 'optional')
                        <x-icons.circle-minus width="15" height="15" />
                    @else
                        @if ($isLocked)
                            <span x-show="nodeStatus === 'locked'"><x-icons.lock-keyhole width="15" height="15" data-bp-locked-node /></span>
                        @endif
                        <span x-show="nodeStatus === 'pending'" @if ($nodeStatus !== 'pending') x-cloak @endif>
                            <x-icons.clock width="15" height="15" />
                        </span>
                    @endif
                </span>
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeLifecycleStep === '{{ $id }}' }">
                    @if ($id === 'dnd-requirements')
                        <div class="pl-rail-validity-row">
                            <h3 class="pl-lifecycle-step-title">{{ $title }}</h3>
                            <span class="pl-rail-validity font-semibold">Validity</span>
                        </div>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="pl-lifecycle-card-trigger min-w-0 flex-1" @click="focusLifecycleStep('{{ $id }}', '{{ $card['anchor'] }}')">
                                <span class="pl-lifecycle-step-title">{{ $title }}</span>
                            </button>
                        </div>
                    @endif
                    @if ($id === 'business-permit')
                        <div class="pl-rail-validity-row">
                            <span class="inline-flex items-center gap-1.5 text-xs text-[var(--ui-ink-muted)]">
                                @if ($isLocked)
                                    <span x-show="nodeStatus === 'locked'"><x-icons.lock-keyhole width="13" height="13" aria-hidden="true" data-bp-locked-card /></span>
                                    <span x-text="nodeStatus === 'locked' ? 'Locked' : (nodeStatus === 'pending' ? 'Pending' : 'Not Started')">Locked</span>
                                @elseif ($businessPermitPackage?->isIssued())
                                    Issued
                                @else
                                    <span x-text="nodeStatus === 'pending' ? 'Pending' : 'Not Started'">{{ $nodeStatus === 'pending' ? 'Pending' : 'Not Started' }}</span>
                                @endif
                            </span>
                            @if ($recordedBusinessPermitStatus !== 'issued' || ! isset($card['documents']['permit']))
                                @include('permits-licenses.sites.partials.checklist-validity', ['validity' => ['date' => null, 'label' => '—']])
                            @endif
                        </div>
                        @if ($recordedBusinessPermitStatus === 'issued' && $card['documents'])
                            <ul>
                                @foreach ($card['documents'] as $key => $file)
                                    <li id="rail-doc-business-permit-{{ $key }}" class="pl-rail-document" data-validity-state="{{ $file['validity']['state'] }}">
                                        @include('permits-licenses.sites.partials.checklist-file-row', ['doc' => $file + ['key' => $key, 'label' => $file['title']]])
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @elseif ($id === 'dnd-requirements')
                        <ul class="pl-rail-dnd-documents">
                            @foreach ($dndRequirements as $doc)
                                <li id="rail-doc-{{ $doc['key'] }}" data-section="{{ $doc['section'] }}" class="pl-checklist-row pl-rail-validity-row pl-rail-document"
                                    data-validity-state="{{ $doc['validity']['state'] }}">
                                    @include('permits-licenses.sites.partials.checklist-document-label', ['previewName' => true])
                                    @include('permits-licenses.sites.partials.checklist-validity', ['validity' => $doc['validity']])
                                    @if ($doc['eval']['can_decide'] && $doc['eval']['can_mark_na'])
                                        <div class="col-span-2 pl-5">
                                            @include('permits-licenses.sites.partials.checklist-decision', ['optional' => $doc['is_not_applicable']])
                                        </div>
                                    @endif
                                    @if ($canManageBaseline && ! $dealerClosed && ! $doc['eval']['is_auto_resolved'])
                                        <div class="col-span-2 pl-5">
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
                    @elseif ($items->isNotEmpty())
                        <ul class="grid gap-1">
                            @foreach ($items as $item)
                                @php
                                    $doc = $byKey->get($item['key']);
                                    $hasFile = $item['has_stored_file'] && $item['status'] !== 'not_applicable';
                                @endphp
                                <li id="rail-doc-{{ $item['key'] }}" data-section="{{ $doc['section'] ?? $id }}" class="pl-rail-document grid min-w-0 gap-1 text-xs"
                                    data-validity-state="{{ $item['validity']['state'] }}">
                                    @if ($hasFile)
                                        @include('permits-licenses.sites.partials.checklist-file-row', [
                                            'doc' => $item + ['label' => $item['document']],
                                            'showCompleteIcon' => ! in_array($id, ['sanitary', 'dti', 'bfp', 'insurance', 'bir', 'denr'], true),
                                        ])
                                    @elseif ($items->count() > 1)
                                        <div class="pl-rail-validity-row">
                                            <span class="min-w-0 break-words pl-rail-document-name">{{ $item['document'] }}</span>
                                            @include('permits-licenses.sites.partials.checklist-validity', ['validity' => $item['validity']])
                                        </div>
                                    @endif
                                    <div @class(['pl-rail-validity-row' => ! $hasFile && $items->count() === 1])>
                                        @if (in_array($item['status'], ['missing', 'undecided', 'pending'], true))
                                            <span class="text-[var(--ui-ink-muted)]"
                                                x-text="checklistStatus('not-started', @js($id), @js($item['key'])) === 'pending' ? 'Pending' : 'Not Started'">Not Started</span>
                                        @elseif (! $hasFile || ! in_array($item['status'], ['valid', 'expired'], true))
                                            <span class="text-[var(--ui-ink-muted)]">{{ match ($item['status']) {
                                                'not_applicable' => 'Optional', 'expired' => 'Expired',
                                                'locked' => 'Locked', 'address_pending' => 'Address review',
                                                'rating_needed' => 'Rating needed', 'valid' => 'Completed', default => 'Pending',
                                            } }}</span>
                                        @endif
                                        @if (! $hasFile && $items->count() === 1)
                                            @include('permits-licenses.sites.partials.checklist-validity', ['validity' => $item['validity']])
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</aside>
