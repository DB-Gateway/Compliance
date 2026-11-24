@props([
    'caption' => null,
    'responsive' => 'stacked',
])

@php
    $tableClass = trim('ui-table '.($responsive === 'stacked' ? 'ui-table-stacked' : ''));
@endphp

<section {{ $attributes->merge(['class' => 'ui-table-panel']) }}>
    @isset($toolbar)
        <div class="ui-table-toolbar">
            {{ $toolbar }}
        </div>
    @endisset

    <div class="ui-table-wrap">
        <table class="{{ $tableClass }}">
            @if ($caption)
                <caption class="sr-only">{{ $caption }}</caption>
            @endif

            @isset($head)
                <thead>
                    {{ $head }}
                </thead>
            @endisset

            <tbody>
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @isset($empty)
        <div class="ui-table-empty">
            {{ $empty }}
        </div>
    @endisset

    @isset($pagination)
        <div class="ui-table-pagination">
            {{ $pagination }}
        </div>
    @endisset
</section>
