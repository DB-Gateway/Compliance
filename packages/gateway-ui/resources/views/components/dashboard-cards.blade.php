@props([
    'columns' => 4,
    'ariaLabel' => 'Dashboard summary',
])

@php
    $colCount = (int) $columns;
    $gridClass = match ($colCount) {
        1 => 'gateway-ui-branch-summary gateway-ui-branch-summary-cols-1',
        2 => 'gateway-ui-branch-summary gateway-ui-branch-summary-cols-2',
        3 => 'gateway-ui-branch-summary gateway-ui-branch-summary-cols-3 without-concerns',
        5 => 'gateway-ui-branch-summary gateway-ui-branch-summary-cols-5',
        default => 'gateway-ui-branch-summary gateway-ui-branch-summary-cols-4',
    };
@endphp

<section {{ $attributes->class([$gridClass]) }} aria-label="{{ $ariaLabel }}">
    {{ $slot }}
</section>
