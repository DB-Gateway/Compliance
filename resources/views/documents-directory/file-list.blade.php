@if ($sectionFiles->isNotEmpty())
    @php($properties = fn ($file) => json_encode($file['properties'] ?? $file['storage'] ?? [
        'title' => $file['title'],
        'type' => $label,
        'filename' => $file['file_name'],
        'created' => $file['date']?->format('M j, Y, g:i A'),
        'evidenceUrl' => $file['evidence_url'] ?? null,
        'sharedLease' => $file['shared_lease'] ?? false,
    ], JSON_UNESCAPED_SLASHES))
    <ul @class(['pl-fm-table-wrap', 'm-3' => $key !== 'storage']) x-show="viewMode === 'list'" x-cloak>
        @foreach ($sectionFiles as $file)
            @php($itemKey = 'file-'.$file['id'])
            <li data-directory-item="{{ $properties($file) }}" data-directory-key="{{ $itemKey }}" class="border-b border-[var(--ui-border)] last:border-b-0"
                :class="{ 'is-selected': selected === @js($itemKey) }">
                <div class="grid grid-cols-[minmax(0,3fr)_minmax(0,2fr)_5rem] items-center gap-3 px-3.5 py-3 cursor-pointer select-none hover:bg-[var(--ui-surface-subtle)]"
                    tabindex="0" @click="selectItem(@js($itemKey))" @keydown.space.self.prevent="selectItem(@js($itemKey))"
                @if ($file['available'])
                    @dblclick="$el.querySelector('button').click()"
                    @keydown.enter.self.prevent="$el.querySelector('button').click()"
                @endif>
                <div class="pl-fm-file-cell min-w-0">
                    <span class="pl-fm-file-icon" aria-hidden="true"><x-icons.file-text width="17" height="17" /></span>
                    @include('documents-directory.file-name')
                    @if (!empty($file['archived']))
                        <x-ui.badge variant="neutral" size="sm" class="shrink-0">Archived</x-ui.badge>
                    @endif
                </div>
                <div class="min-w-0">@include('documents-directory.file-validity')</div>
                <div class="flex justify-end" @dblclick.stop>@include('documents-directory.file-actions')</div>
                </div>
            </li>
        @endforeach
    </ul>

    <ul @class(['pl-fm-file-grid', 'm-3' => $key !== 'storage']) x-show="viewMode === 'grid'">
        @foreach ($sectionFiles as $file)
            @include('documents-directory.file-tile')
        @endforeach
    </ul>
@endif
