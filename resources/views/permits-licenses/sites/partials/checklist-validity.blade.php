@if ($validity['date'])
    <span class="inline-flex items-center gap-1">
        <time datetime="{{ $validity['date'] }}" title="{{ $validity['date'] }}" class="pl-rail-validity font-medium tabular-nums">
            @if ($validity['state'] === 'expiring')<span class="sr-only">Expiring. </span>@endif
            {{ $validity['label'] }}
        </time>
        @if (! empty($renewUrl) && in_array($validity['state'], ['expiring', 'expired'], true))
            <a href="{{ $renewUrl }}"
               class="inline-flex shrink-0 items-center justify-center rounded p-0.5 transition-colors {{ $validity['state'] === 'expired' ? 'text-[var(--ui-status-danger,#dc2626)] hover:bg-red-50' : 'text-[var(--ui-status-current,#b45309)] hover:bg-amber-50' }}"
               title="{{ $renewLabel ?? 'Renew document' }}"
               aria-label="{{ $renewLabel ?? 'Renew document' }}">
                <x-icons.triangle-alert width="13" height="13" aria-hidden="true" />
            </a>
        @endif
    </span>
@elseif ($validity['label'] === 'n/a')
    <span class="pl-rail-validity" title="Validity not applicable">n/a</span>
@else
    <span class="pl-rail-validity">
        <span class="sr-only">No validity date</span><span aria-hidden="true">—</span>
    </span>
@endif
