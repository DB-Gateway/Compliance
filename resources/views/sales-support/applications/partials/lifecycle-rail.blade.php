<aside id="lto-lifecycle-rail" class="pl-lifecycle-rail" aria-labelledby="lto-checklist-title">
    <div class="pl-lifecycle-head">
        <h2 id="lto-checklist-title" class="pl-lifecycle-title">{{ $railTitle ?? 'LTO application lifecycle' }}</h2>
        <div class="pl-lifecycle-sub">
            <span><span x-text="ready">0</span> of {{ count($sections) }} sections ready</span>
            <strong x-text="percent + '%'">0%</strong>
        </div>
        <div class="pl-lifecycle-bar" role="progressbar" aria-label="{{ $progressLabel ?? 'LTO application progress' }}"
            :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100">
            <div class="pl-lifecycle-bar-fill" :style="{ width: percent + '%' }" :class="{ 'is-complete': percent === 100 }"></div>
        </div>
    </div>
    <ul class="pl-lifecycle-list">
        @if ($showAccreditationStep ?? false)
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
                    <a class="pl-lifecycle-card-trigger" href="#section-lto-accreditation" @click.prevent="focusSection('lto-accreditation')">
                        <span class="pl-lifecycle-step-title">LTO Accreditation</span>
                    </a>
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
                </div>
            </li>
        @endif
        @foreach ($sections as $id => $section)
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $id }}">
                <span class="pl-lifecycle-node" aria-hidden="true" :class="{
                    'is-completed': status('{{ $id }}') === 'Completed',
                    'is-incomplete': status('{{ $id }}') === 'In progress' || status('{{ $id }}') === 'Pending',
                    'is-not-started': status('{{ $id }}') === 'Not started'
                }">
                    <span x-show="status('{{ $id }}') === 'Completed'" x-cloak><x-icons.check width="15" height="15" /></span>
                    <span x-show="status('{{ $id }}') === 'In progress' || status('{{ $id }}') === 'Pending'" x-cloak><x-icons.clock width="15" height="15" /></span>
                </span>
                <div class="pl-lifecycle-card" :class="{ 'is-selected': activeSection === '{{ $id }}' }">
                    <a class="pl-lifecycle-card-trigger" href="#section-{{ $id }}" @click.prevent="focusSection('{{ $id }}')">
                        <span class="pl-lifecycle-step-title">{{ $section['title'] }}</span>
                    </a>
                    <ul class="grid gap-1">
                        @foreach ($section['items'] as $item)
                            <li class="grid min-w-0 gap-1 text-xs">
                                @if (count($section['items']) > 1)
                                    <span>{{ $item['label'] }}</span>
                                @endif
                                <span class="text-[var(--ui-ink-muted)]"
                                    x-text="dirty['{{ $item['key'] }}'] ? '{{ in_array($item['key'], ['signed-form', 'renewal-signed-form'], true) ? 'Pending' : 'Unsaved changes' }}' : (itemComplete('{{ $item['key'] }}') ? 'Saved' : 'Not started')">Not started</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </li>
        @endforeach
    </ul>
</aside>
