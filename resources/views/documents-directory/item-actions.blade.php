<template x-teleport="body">
<div id="dnd-directory-item-menu" class="dnd-item-actions" x-cloak x-show.immediate="contextMenuOpen"
    role="group" :aria-label="'Actions for ' + (actionItem.title || '')">
    <span class="block truncate px-2 py-1.5 text-xs font-semibold" x-text="actionItem.title"></span>
    @foreach (['rename' => 'pencil', 'replace' => 'refresh-cw', 'delete' => 'trash-2', 'properties' => 'clipboard-list'] as $action => $icon)
        <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm w-full !justify-start"
            @if ($action === 'rename') x-show="actionItem.url"
            @elseif ($action === 'replace') x-show="actionItem.evidenceUrl || actionItem.replaceUrl"
            @elseif ($action === 'delete') x-show="actionItem.url || actionItem.evidenceUrl || actionItem.deleteUrl" @endif
            :aria-label="'{{ ucfirst($action) }} ' + actionItem.title" aria-haspopup="dialog"
            @click="showItemDialog('{{ $action }}')">
            <x-dynamic-component :component="'icons.'.$icon" width="15" height="15" />
            {{ $action === 'replace' ? 'Replace file' : ucfirst($action) }}
        </button>
    @endforeach
</div>
</template>
