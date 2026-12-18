@props(['id', 'label', 'count', 'variant', 'documents', 'emptyMessage', 'href' => null, 'completed' => false, 'receiptStatus' => false, 'completionText' => null, 'showReceivedCount' => false, 'compactReceivedCount' => false, 'hideReceivedSuffix' => false])

@php
    $triggerClass = 'inline-flex w-fit cursor-pointer items-center rounded border px-1.5 py-0.5 text-left text-[11px] leading-tight font-medium transition-opacity hover:opacity-85 focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]';
    $triggerClass .= ' '.($completed ? 'ui-badge-resolved' : ($count > 0 ? 'ui-badge-'.$variant : 'ui-badge-neutral'));
    $displayCount = $showReceivedCount ? collect($documents)->where('passes_gate', true)->count() : $count;
    $rowClass = 'flex items-center gap-1.5 px-1 py-1';
    $linkClass = $rowClass.' rounded text-inherit no-underline transition-colors hover:bg-[var(--ui-surface-subtle)] focus-visible:outline-2 focus-visible:outline-[var(--ui-focus-outline)]';
@endphp

@if ($href)
    <a href="{{ $href }}" id="{{ $id }}-trigger" data-request-preview-target="{{ $id }}"
        data-permit-request-trigger class="{{ $triggerClass }}">
@else
    <button type="button" id="{{ $id }}-trigger" popovertarget="{{ $id }}"
        data-permit-request-trigger class="{{ $triggerClass }}">
@endif
    @if ($completed)
        <span>{{ $completionText ?? ($receiptStatus ? 'All files received' : $label) }}</span>
    @else
        <span>{{ $label }}@if (! $compactReceivedCount || $displayCount > 0) - <span class="font-semibold tabular-nums">{{ $displayCount }} {{ Str::plural('file', $displayCount) }}{{ $showReceivedCount && ! $compactReceivedCount && ! $hideReceivedSuffix ? ' received' : '' }}</span>@endif</span>
    @endif
@if ($href)
    </a>
@else
    </button>
@endif
<div id="{{ $id }}" popover="auto" data-permit-request-preview
    role="group" aria-labelledby="{{ $id }}-trigger"
    class="fixed inset-auto m-0 max-h-[calc(100dvh-1rem)] w-64 max-w-[calc(100vw-1rem)] overflow-auto rounded-md border border-[var(--ui-divider)] bg-[var(--ui-surface)] p-1.5 text-left text-[11px] leading-tight text-[var(--ui-ink)] shadow-md">
    @if ($documents !== [])
        @if (($receiptStatus || $completionText) && $completed)
            <p class="px-1 py-1 font-semibold">{{ $label }}</p>
        @endif
        <ul class="grid gap-0.5">
            @foreach ($documents as $item)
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
    @else
        <p class="p-1 text-[var(--ui-ink-muted)]">{{ $emptyMessage }}</p>
    @endif
</div>
