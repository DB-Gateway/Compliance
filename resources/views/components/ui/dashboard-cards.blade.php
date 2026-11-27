@props([
    'columns' => 4,
    'ariaLabel' => 'Dashboard summary',
])

@php
    $colCount = (int) $columns;
    $gridClass = match ($colCount) {
        1 => 'branch-summary branch-summary-cols-1',
        2 => 'branch-summary branch-summary-cols-2',
        3 => 'branch-summary branch-summary-cols-3 without-concerns',
        5 => 'branch-summary branch-summary-cols-5',
        default => 'branch-summary branch-summary-cols-4',
    };
@endphp

<section {{ $attributes->class([$gridClass]) }} aria-label="{{ $ariaLabel }}">
    {{ $slot }}
</section>
