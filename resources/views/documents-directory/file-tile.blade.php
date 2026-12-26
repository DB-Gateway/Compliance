@php
    $preview = \Illuminate\Support\Arr::only($file, ['title', 'file_name', 'mime_type', 'preview_url', 'download_url', 'reference_number']);
    $optionsId = 'dnd-file-options-'.$file['id'];
    $itemKey = 'file-'.$file['id'];
@endphp

<li class="pl-fm-file-card relative !justify-start select-none cursor-pointer" data-directory-item="{{ $properties($file) }}" data-directory-key="{{ $itemKey }}"
    :class="{ 'is-selected': selected === @js($itemKey) }"
    @click="selectItem(@js($itemKey))" @keydown.space.self.prevent="selectItem(@js($itemKey))" tabindex="0"
    @if ($file['available'])
        @dblclick="openPreview(@js($preview))" @keydown.enter.self.prevent="openPreview(@js($preview))"
    @endif>
    <div class="flex justify-center">
        @if ($file['available'])
            <button type="button" class="pl-fm-file-icon !size-14 cursor-pointer"
                aria-label="Open {{ $file['file_name'] }}" aria-haspopup="dialog"
                @click="if (!$event.detail) openPreview(@js($preview))" @keydown.space.prevent="selectItem(@js($itemKey))">
                <x-icons.file-text width="28" height="28" />
            </button>
            <button type="button" class="pl-fm-icon-action absolute right-2 top-2" @click.stop @dblclick.stop popovertarget="{{ $optionsId }}"
                aria-label="File options for {{ $file['file_name'] }}" title="File options">
                <x-icons.ellipsis width="17" height="17" />
            </button>
            <div id="{{ $optionsId }}" popover @click.stop @dblclick.stop
                class="dnd-file-options min-w-32 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] p-1 shadow-md">
                <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm w-full !justify-start"
                    aria-haspopup="dialog" @click="$el.closest('[popover]').hidePopover(); openPreview(@js($preview))">
                    Open
                </button>
                <x-ui.button :href="$file['download_url']" variant="ghost" size="sm" class="w-full !justify-start"
                    @click="$el.closest('[popover]').hidePopover()">
                    Download
                </x-ui.button>
            </div>
        @else
            <span class="pl-fm-file-icon !size-14" aria-hidden="true"><x-icons.file-text width="28" height="28" /></span>
        @endif
    </div>
    <div class="text-center">@include('documents-directory.file-name')</div>
    @if (!empty($file['archived']))
        <div class="flex justify-center"><x-ui.badge variant="neutral" size="sm">Archived</x-ui.badge></div>
    @endif
    @if (isset($file['expiry']))
        <div class="text-center">@include('documents-directory.file-validity')</div>
    @endif
</li>
