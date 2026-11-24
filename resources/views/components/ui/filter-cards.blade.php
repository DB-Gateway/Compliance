@props([
    'cards' => [],
    'route',
    'activeFilters' => [],
    'preserve' => [],
    'columns' => null,
    'ariaLabel' => 'Summary filters',
    'small' => true,
])

@php
    $cleanParams = static fn (array $params): array => array_filter(
        $params,
        static fn ($value) => $value !== null && $value !== ''
    );

    $managedKeys = [];
    foreach ($cards as $card) {
        foreach (array_keys($card['filter'] ?? []) as $key) {
            $managedKeys[$key] = true;
        }
        foreach ($card['substats'] ?? [] as $stat) {
            foreach (array_keys($stat['filter'] ?? []) as $key) {
                $managedKeys[$key] = true;
            }
        }
    }
    $managedKeys = array_keys($managedKeys);

    $currentFilter = $cleanParams(\Illuminate\Support\Arr::only($activeFilters, $managedKeys));
    $preservedParams = $cleanParams($preserve);
    $buildUrl = static fn (array $target = []): string => route($route, array_merge($preservedParams, $cleanParams($target)));

    $colCount = (int) ($columns ?? count($cards));
    $gridClass = match ($colCount) {
        2 => 'branch-summary branch-summary-cols-2',
        3 => 'branch-summary branch-summary-cols-3 without-concerns',
        5 => 'branch-summary branch-summary-cols-5',
        default => 'branch-summary branch-summary-cols-4',
    };
@endphp

<section {{ $attributes->class([$gridClass]) }} aria-label="{{ $ariaLabel }}">
    @foreach ($cards as $card)
        @php
            $cardTarget = $cleanParams($card['filter'] ?? []);
            $isCardActive = $cardTarget !== [] && $cardTarget === $currentFilter;
            $cardHref = array_key_exists('href', $card)
                ? $card['href']
                : ($cardTarget !== [] ? ($isCardActive ? $buildUrl() : $buildUrl($cardTarget)) : null);

            $substats = [];
            foreach ($card['substats'] ?? [] as $stat) {
                $statTarget = $cleanParams($stat['filter'] ?? []);
                $isStatActive = $statTarget !== [] && $statTarget === $currentFilter;
                $substats[] = [
                    'state' => $stat['state'] ?? 'default',
                    'label' => $stat['label'],
                    'count' => $stat['count'] ?? 0,
                    'active' => $isStatActive,
                    'href' => $stat['href'] ?? ($isStatActive ? $buildUrl() : $buildUrl($statTarget)),
                ];
            }
        @endphp
        <x-ui.dashboard-card
            :small="$card['small'] ?? $small"
            :title="$card['title']"
            :href="$cardHref"
            :value="$card['value'] ?? null"
            :hint="$card['hint'] ?? null"
            :icon="$card['icon'] ?? 'inbox'"
            :tone="$card['tone'] ?? 'request'"
            :active="$isCardActive"
            :substats="$substats"
        />
    @endforeach
</section>
