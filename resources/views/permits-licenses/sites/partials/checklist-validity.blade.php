@if ($validity['date'])
    <time datetime="{{ $validity['date'] }}" title="{{ $validity['date'] }}" class="pl-rail-validity font-medium tabular-nums">
        @if ($validity['state'] === 'expiring')<span class="sr-only">Expiring soon. </span>@endif
        {{ $validity['label'] }}
    </time>
@elseif ($validity['label'] === 'n/a')
    <span class="pl-rail-validity" title="Validity not applicable">n/a</span>
@else
    <span class="pl-rail-validity">
        <span class="sr-only">No validity date</span><span aria-hidden="true">—</span>
    </span>
@endif
