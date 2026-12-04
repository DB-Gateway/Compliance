<aside id="lto-lifecycle-rail" class="pl-lifecycle-rail" aria-labelledby="lto-checklist-title">
    <div class="pl-lifecycle-head">
        <h2 id="lto-checklist-title" class="pl-lifecycle-title">LTO application lifecycle</h2>
        <div class="pl-lifecycle-sub">
            <span><span x-text="ready">0</span> of {{ count($sections) }} sections ready</span>
            <strong x-text="percent + '%'">0%</strong>
        </div>
        <div class="pl-lifecycle-bar" role="progressbar" aria-label="LTO application progress"
            :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100">
            <div class="pl-lifecycle-bar-fill" :style="{ width: percent + '%' }" :class="{ 'is-complete': percent === 100 }"></div>
        </div>
    </div>
    <ul class="pl-lifecycle-list">
        @foreach ($sections as $id => $section)
            <li class="pl-lifecycle-item" data-lifecycle-step="{{ $id }}">
                <span class="pl-lifecycle-node" aria-hidden="true" :class="{
                    'is-completed': status('{{ $id }}') === 'Completed',
                    'is-incomplete': status('{{ $id }}') === 'In progress',
                    'is-not-started': status('{{ $id }}') === 'Not started'
                }">
                    <span x-show="status('{{ $id }}') === 'Completed'" x-cloak><x-icons.check width="15" height="15" /></span>
                    <span x-show="status('{{ $id }}') === 'In progress'" x-cloak><x-icons.clock width="15" height="15" /></span>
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
                                    x-text="dirty['{{ $item['key'] }}'] ? 'Unsaved changes' : (saved['{{ $item['key'] }}'] ? 'Saved' : 'Not started')">Not started</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </li>
        @endforeach
    </ul>
</aside>
