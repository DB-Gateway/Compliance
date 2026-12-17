@props(['label', 'column', 'sort', 'class' => ''])
@php
    $active = $sort['column'] === $column;
    $next = $active && $sort['direction'] === 'asc' ? 'desc' : 'asc';
    $query = array_merge(request()->except(['page', 'sort_by', 'sort']), ['sort_by' => $column, 'sort' => $next]);
@endphp
<th scope="col" class="{{ $class }}" @if ($active) aria-sort="{{ $sort['direction'] === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a class="inline-flex items-center gap-1 rounded text-inherit no-underline hover:text-[var(--ui-cobalt-600)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ui-focus-outline)]"
        href="{{ request()->url().'?'.http_build_query($query) }}"
        aria-label="{{ $label }}, {{ $active ? ($sort['direction'] === 'asc' ? 'sorted ascending' : 'sorted descending') : 'not sorted' }}; sort {{ $next === 'asc' ? 'ascending' : 'descending' }}">
        <span>{{ $label }}</span>
        <x-icons.chevron-down width="15" height="15" aria-hidden="true" :class="($active && $sort['direction'] === 'asc' ? 'rotate-180 ' : '').($active ? '' : 'opacity-50')" />
    </a>
</th>
