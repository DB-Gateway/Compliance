@php
    $storageTypes ??= \App\Models\DocumentStorageItem::TYPES;
    $canCreateCompany ??= $companyRoot;
    $canArchive ??= false;
@endphp
<button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" popovertarget="directory-create-menu">
    <x-icons.plus width="16" height="16" /> Create <x-icons.chevron-down width="13" height="13" />
</button>
<div id="directory-create-menu" popover
    class="dnd-file-options w-56 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-surface)] p-1 shadow-md">
    @foreach ($storageTypes as $kind => [$label, $icon])
        <button type="button" class="ui-btn ui-btn-ghost w-full !justify-start" aria-haspopup="dialog"
            @click="$el.closest('[popover]').hidePopover(); document.getElementById('storage-{{ $kind }}').showModal()">
            <x-dynamic-component :component="'icons.'.$icon" width="16" height="16" /> {{ $label }}
        </button>
    @endforeach
    @if ($canArchive)
        <hr class="my-1 border-[var(--ui-border)]">
        <button type="button" class="ui-btn ui-btn-ghost w-full !justify-start" aria-haspopup="dialog"
            @click="$el.closest('[popover]').hidePopover(); document.getElementById('directory-archive-dialog').showModal()">
            <x-icons.history width="16" height="16" /> Archive past document
        </button>
    @endif
    @if ($canCreateCompany)
        <hr class="my-1 border-[var(--ui-border)]">
        <button type="button" class="ui-btn ui-btn-ghost w-full !justify-start" aria-haspopup="dialog"
            @click="$el.closest('[popover]').hidePopover(); $refs.createCompany.showModal()">
            <x-icons.building-2 width="16" height="16" /> Create Company
        </button>
    @endif
</div>
