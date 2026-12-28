@php
    $mode ??= 'list';
    $previewPayload = [
        'title' => ($doc['title'] ?? $doc['name']).(isset($presetName) ? ' — '.$presetName : ''),
        'file_name' => $doc['name'],
        'mime_type' => $doc['mime_type'],
        'preview_url' => $doc['preview_url'],
        'download_url' => $doc['download_url'],
    ];
    $optionsId = 'preset-file-options-'.md5(($presetName ?? '').'-'.$doc['id'].'-'.$mode);
@endphp

@if ($mode === 'grid')
    <li class="pl-fm-file-card relative !justify-start select-none cursor-pointer"
        tabindex="0"
        @if ($doc['available'])
            @dblclick="openPreview(@js($previewPayload))"
            @keydown.enter.self.prevent="openPreview(@js($previewPayload))"
        @endif>
        <div class="flex justify-center">
            @if ($doc['available'] && $doc['is_image'])
                <button type="button"
                    class="h-14 w-14 overflow-hidden rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)] cursor-pointer"
                    aria-label="Open {{ $doc['name'] }}" aria-haspopup="dialog"
                    @click="openPreview(@js($previewPayload))">
                    <img src="{{ $doc['preview_url'] }}" alt="{{ $doc['name'] }}" class="h-full w-full object-cover" loading="lazy">
                </button>
            @elseif ($doc['is_pdf'])
                <button type="button"
                    class="flex h-14 w-14 flex-col items-center justify-center rounded-lg border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c] cursor-pointer"
                    aria-label="Open {{ $doc['name'] }}" aria-haspopup="dialog"
                    @if ($doc['available']) @click="openPreview(@js($previewPayload))" @else disabled @endif>
                    <x-icons.file-text width="24" height="24" />
                    <span class="text-[10px] font-extrabold leading-none">PDF</span>
                </button>
            @else
                <span class="pl-fm-file-icon !size-14" aria-hidden="true"><x-icons.file-text width="28" height="28" /></span>
            @endif

            @if ($doc['available'])
                <button type="button" class="pl-fm-icon-action absolute right-2 top-2" @click.stop @dblclick.stop popovertarget="{{ $optionsId }}"
                    aria-label="File options for {{ $doc['name'] }}" title="File options">
                    <x-icons.ellipsis width="17" height="17" />
                </button>
                <div id="{{ $optionsId }}" popover @click.stop @dblclick.stop
                    class="dnd-file-options min-w-32 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] p-1 shadow-md">
                    <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm w-full !justify-start"
                        aria-haspopup="dialog" @click="$el.closest('[popover]').hidePopover(); openPreview(@js($previewPayload))">
                        Open
                    </button>
                    <x-ui.button :href="$doc['download_url']" variant="ghost" size="sm" class="w-full !justify-start"
                        @click="$el.closest('[popover]').hidePopover()">
                        Download
                    </x-ui.button>
                </div>
            @endif
        </div>
        <div class="text-center">
            <div class="pl-fm-file-title" title="{{ $doc['title'] }}">{{ $doc['title'] }}</div>
            <div class="pl-fm-file-name" title="{{ $doc['name'] }}">
                {{ $doc['name'] }}{{ $doc['available'] ? '' : ' (file unavailable)' }}
            </div>
            @if ($doc['uploaded_label'])
                <div class="mt-0.5 text-[11px] text-[var(--ui-ink-muted)]">{{ $doc['uploaded_label'] }}</div>
            @endif
        </div>
    </li>
@else
    <li class="border-b border-[var(--ui-border)] last:border-b-0">
        <div class="grid grid-cols-[minmax(0,3fr)_minmax(0,1.5fr)_5rem] items-center gap-3 px-3.5 py-3 cursor-pointer select-none hover:bg-[var(--ui-surface-subtle)]"
            tabindex="0"
            @if ($doc['available'])
                @dblclick="openPreview(@js($previewPayload))"
                @keydown.enter.self.prevent="openPreview(@js($previewPayload))"
            @endif>
            <div class="pl-fm-file-cell min-w-0">
                @if ($doc['available'] && $doc['is_image'])
                    <span class="h-10 w-10 shrink-0 overflow-hidden rounded-md border border-[var(--ui-border)] bg-[var(--ui-surface-subtle)]">
                        <img src="{{ $doc['preview_url'] }}" alt="{{ $doc['name'] }}" class="h-full w-full object-cover" loading="lazy">
                    </span>
                @elseif ($doc['is_pdf'])
                    <span class="flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-md border border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]" aria-hidden="true">
                        <x-icons.file-text width="16" height="16" />
                        <span class="text-[9px] font-extrabold leading-none">PDF</span>
                    </span>
                @else
                    <span class="pl-fm-file-icon" aria-hidden="true"><x-icons.file-text width="17" height="17" /></span>
                @endif
                <div class="min-w-0">
                    <div class="pl-fm-file-title" title="{{ $doc['title'] }}">{{ $doc['title'] }}</div>
                    <div class="pl-fm-file-name" title="{{ $doc['name'] }}">
                        {{ $doc['name'] }}{{ $doc['available'] ? '' : ' (file unavailable)' }}
                    </div>
                    @if ($doc['uploaded_label'])
                        <div class="text-[11px] text-[var(--ui-ink-muted)]">{{ $doc['uploaded_label'] }}</div>
                    @endif
                </div>
            </div>
            <div class="min-w-0 text-xs text-[var(--ui-ink-muted)]">
                {{ $doc['is_pdf'] ? 'PDF Document' : ($doc['is_image'] ? 'Image' : 'File') }}
                @if ($doc['size_label'])
                    · {{ $doc['size_label'] }}
                @endif
            </div>
            <div class="flex justify-end" @dblclick.stop>
                @if ($doc['available'])
                    <div class="pl-fm-row-actions justify-end">
                        <button type="button" class="pl-fm-icon-action" aria-label="Preview {{ $doc['name'] }}"
                            aria-haspopup="dialog" title="Preview" @click.stop="openPreview(@js($previewPayload))">
                            <x-icons.eye width="15" height="15" />
                        </button>
                        <a href="{{ $doc['download_url'] }}" class="pl-fm-icon-action" aria-label="Download {{ $doc['name'] }}" title="Download" @click.stop>
                            <x-icons.download width="15" height="15" />
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </li>
@endif
