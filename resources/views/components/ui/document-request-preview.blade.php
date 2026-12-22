@props(['id', 'label', 'documents', 'emptyMessage', 'href' => null, 'documentGroups' => null])

@php
    $triggerClass = 'inline-flex w-fit cursor-pointer items-center rounded border px-1.5 py-0.5 text-left text-[11px] leading-tight font-medium transition-opacity hover:opacity-85 focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]';
    $pending = collect($documents)->reject(fn ($item) => $item['passes_gate'])->count();
    $triggerClass .= $pending ? ' ui-badge-in-progress' : ' ui-badge-resolved';
    $rowClass = 'flex items-center gap-1.5 px-1 py-1';
    $linkClass = $rowClass.' rounded text-inherit no-underline transition-colors hover:bg-[var(--ui-surface-subtle)] focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]';
    $groups = $documentGroups ?? [$label => $documents];
@endphp

@if ($href)
    <a href="{{ $href }}" id="{{ $id }}-trigger" data-request-preview-target="{{ $id }}"
        data-permit-request-trigger class="{{ $triggerClass }}">
@else
    <button type="button" id="{{ $id }}-trigger" popovertarget="{{ $id }}"
        data-permit-request-trigger class="{{ $triggerClass }}">
@endif
    <span>{{ $pending ? $pending.' Pending' : 'Completed' }}</span>
@if ($href)
    </a>
@else
    </button>
@endif
<div id="{{ $id }}" popover="auto" data-permit-request-preview
    role="group" aria-labelledby="{{ $id }}-trigger"
    class="fixed inset-auto m-0 max-h-[calc(100dvh-1rem)] w-64 max-w-[calc(100vw-1rem)] overflow-auto rounded-md border border-[var(--ui-divider)] bg-[var(--ui-surface)] p-1.5 text-left text-[11px] leading-tight text-[var(--ui-ink)] shadow-md">
    @forelse (array_filter($groups) as $heading => $items)
        @if ($heading !== '')
            <p @class(['px-1 py-1 font-semibold', 'mt-1 border-t border-[var(--ui-divider)]' => ! $loop->first])>{{ $heading }}</p>
        @endif
        <ul class="grid gap-0.5">
            @foreach ($items as $item)
                @php
                    $statusLabel = match ($item['status']) {
                        'valid' => 'Complete',
                        'expired' => 'Expired',
                        'address_pending' => 'Address review',
                        'undecided' => 'Decision needed',
                        default => 'Pending',
                    };
                    $iconTone = match (true) {
                        $item['passes_gate'] => 'text-[var(--ui-status-done)]',
                        $item['status'] === 'expired' => 'text-[var(--ui-status-danger)]',
                        default => 'text-[var(--ui-status-current-accent,#d97706)]',
                    };
                @endphp
                @if (isset($item['url']))
                    <li><a href="{{ $item['url'] }}" class="{{ $linkClass }}">
                @else
                    <li class="{{ $rowClass }}">
                @endif
                    <x-dynamic-component :component="$item['passes_gate'] ? 'icons.check' : 'icons.clock'"
                        width="12" height="12" :class="'size-3 shrink-0 '.$iconTone" />
                    <span class="min-w-0 flex-1 font-medium">{{ $item['label'] }}</span>
                    <span class="shrink-0 text-[var(--ui-ink-muted)]">{{ $statusLabel }}</span>
                @if (isset($item['url']))
                    </a>
                @endif
                </li>
            @endforeach
        </ul>
    @empty
        <p class="p-1 text-[var(--ui-ink-muted)]">{{ $emptyMessage }}</p>
    @endforelse
</div>
