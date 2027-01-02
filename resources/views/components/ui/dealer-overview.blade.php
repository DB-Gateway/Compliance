@props([
    'title' => null,
    'headingTag' => 'h1',
    'reference' => null,
    'classification' => null,
    'company' => null,
    'location' => null,
])

@php
    $tag = in_array($headingTag, ['h1', 'h2', 'h3'], true) ? $headingTag : 'h1';
@endphp

<header {{ $attributes->merge(['class' => 'dr-overview pl-dealer-overview']) }}>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            @isset($leading)
                {{ $leading }}
            @endisset

            @if ($title)
                @if ($tag === 'h1')
                    <h1>{{ $title }}</h1>
                @elseif ($tag === 'h2')
                    <h2 class="pl-overview-title">{{ $title }}</h2>
                @else
                    <h3 class="pl-overview-title">{{ $title }}</h3>
                @endif
            @endif

            @if ($reference)
                <span class="dr-site-chip pl-dealer-reference">{{ $reference }}</span>
            @endif

            @if ($classification)
                <span class="dr-site-chip">{{ $classification }}</span>
            @endif

            @isset($chips)
                {{ $chips }}
            @endisset
        </div>

        @isset($actions)
            {{ $actions }}
        @endisset
    </div>

    @if (filled($company) || filled($location) || isset($metaActions))
        <div class="flex items-center justify-between gap-2">
            <div class="dd-completed-overview-meta">
                @if (filled($company))
                    <p class="dr-company-name">{{ $company }}</p>
                @endif
                @if (filled($location))
                    <span class="dd-completed-overview-location">
                        <x-icons.map-pin width="14" height="14" />
                        <span>{{ $location }}</span>
                    </span>
                @endif
            </div>

            @isset($metaActions)
                {{ $metaActions }}
            @endisset
        </div>
    @endif

    {{ $slot }}
</header>
