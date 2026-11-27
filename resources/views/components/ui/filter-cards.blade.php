@props([
    'cards' => [],
    'route',
    'activeFilters' => [],
    'preserve' => [],
    'columns' => null,
    'ariaLabel' => 'Summary filters',
    'small' => false,
    'statusKey' => 'status',
    'headingTag' => 'h2',
])

@php
    $cleanParams = static function (array $params): array {
        $cleaned = array_filter(
            $params,
            static fn ($value) => $value !== null && $value !== ''
        );
        ksort($cleaned);

        return $cleaned;
    };

    $extractRawSubstats = static function (array $card) use ($cleanParams, $statusKey): ?array {
        if (array_key_exists('substats', $card) && $card['substats'] !== null) {
            return $card['substats'];
        }

        $hasValue = array_key_exists('value', $card) && $card['value'] !== null;
        $hasDefaultProps = array_key_exists('pending', $card) || array_key_exists('completed', $card);

        if ($hasValue && ! $hasDefaultProps) {
            return null;
        }

        $cardTarget = $cleanParams($card['filter'] ?? []);
        $buildDefault = static function (array|int|string $stat, string $state, string $label) use ($cardTarget, $statusKey): array {
            if (! is_array($stat)) {
                $stat = ['count' => $stat];
            }

            if (! array_key_exists('filter', $stat) && ! array_key_exists('href', $stat)) {
                $stat['filter'] = array_merge($cardTarget, [$statusKey => $state]);
            }

            return array_merge([
                'state' => $state,
                'label' => $label,
                'count' => 0,
            ], $stat);
        };

        return [
            $buildDefault($card['pending'] ?? 0, 'pending', 'Pending'),
            $buildDefault($card['completed'] ?? 0, 'completed', 'Completed'),
        ];
    };

    $collectKeys = static function (array $card, array &$managed) use ($extractRawSubstats): void {
        foreach (array_keys($card['filter'] ?? []) as $key) {
            $managed[$key] = true;
        }
        foreach ($extractRawSubstats($card) ?? [] as $stat) {
            if (! is_array($stat)) {
                continue;
            }
            foreach (array_keys($stat['filter'] ?? []) as $key) {
                $managed[$key] = true;
            }
            foreach ($stat['children'] ?? [] as $child) {
                foreach (array_keys($child['filter'] ?? []) as $key) {
                    $managed[$key] = true;
                }
            }
        }
    };

    $managedKeysMap = [];
    foreach ($cards as $entry) {
        if (! empty($entry['stack']) && is_array($entry['stack'])) {
            foreach ($entry['stack'] as $stackedCard) {
                $collectKeys($stackedCard, $managedKeysMap);
            }
        } else {
            $collectKeys($entry, $managedKeysMap);
        }
    }
    $managedKeys = array_keys($managedKeysMap);

    $currentFilter = $cleanParams(\Illuminate\Support\Arr::only($activeFilters, $managedKeys));
    $preservedParams = $cleanParams($preserve);
    $buildUrl = static fn (array $target = []): string => route($route, array_merge($preservedParams, $cleanParams($target)));

    $prepareCard = static function (array $card, bool $defaultSmall) use ($cleanParams, $currentFilter, $buildUrl, $extractRawSubstats): array {
        $cardTarget = $cleanParams($card['filter'] ?? []);
        $isCardActive = $cardTarget !== [] && $cardTarget === $currentFilter;
        $cardHref = array_key_exists('href', $card)
            ? $card['href']
            : ($cardTarget !== [] ? ($isCardActive ? $buildUrl() : $buildUrl($cardTarget)) : null);

        $rawSubstats = $extractRawSubstats($card);
        $substats = null;
        if ($rawSubstats !== null) {
            $substats = [];
            foreach ($rawSubstats as $stat) {
                if (! is_array($stat)) {
                    $stat = ['count' => $stat];
                }

                $statTarget = $cleanParams($stat['filter'] ?? []);
                $children = [];
                $anyChildActive = false;

                foreach ($stat['children'] ?? [] as $child) {
                    $childTarget = $cleanParams($child['filter'] ?? []);
                    $isChildActive = $childTarget !== [] && $childTarget === $currentFilter;
                    if ($isChildActive) {
                        $anyChildActive = true;
                    }
                    $children[] = [
                        'label' => $child['label'],
                        'count' => $child['count'] ?? null,
                        'active' => $isChildActive,
                        'href' => array_key_exists('href', $child)
                            ? $child['href']
                            : ($childTarget !== [] ? ($isChildActive ? $buildUrl() : $buildUrl($childTarget)) : null),
                    ];
                }

                $isDirectStatActive = $statTarget !== [] && $statTarget === $currentFilter;
                $isStatActive = $isDirectStatActive || $anyChildActive;
                $statHref = array_key_exists('href', $stat)
                    ? $stat['href']
                    : ($statTarget !== [] ? ($isDirectStatActive ? $buildUrl() : $buildUrl($statTarget)) : null);

                $substats[] = [
                    'state' => $stat['state'] ?? 'pending',
                    'label' => $stat['label'] ?? '',
                    'count' => $stat['count'] ?? 0,
                    'active' => $isStatActive,
                    'href' => $statHref,
                    'children' => $children,
                    'menu_label' => $stat['menu_label'] ?? null,
                ];
            }
        }

        return [
            'small' => $card['small'] ?? $defaultSmall,
            'title' => $card['title'],
            'href' => $cardHref,
            'value' => $card['value'] ?? null,
            'hint' => $card['hint'] ?? null,
            'icon' => $card['icon'] ?? 'inbox',
            'tone' => $card['tone'] ?? 'request',
            'active' => $isCardActive,
            'substats' => $substats,
        ];
    };

    $colCount = (int) ($columns ?? count($cards));
@endphp

<x-ui.dashboard-cards :columns="$colCount" :aria-label="$ariaLabel" {{ $attributes }}>
    @foreach ($cards as $entry)
        @if (! empty($entry['stack']) && is_array($entry['stack']))
            <x-ui.dashboard-card-stack>
                @foreach ($entry['stack'] as $stackedCard)
                    @php($prepared = $prepareCard($stackedCard, true))
                    <x-ui.dashboard-card
                        :small="$prepared['small']"
                        :title="$prepared['title']"
                        :href="$prepared['href']"
                        :value="$prepared['value']"
                        :hint="$prepared['hint']"
                        :icon="$prepared['icon']"
                        :tone="$prepared['tone']"
                        :active="$prepared['active']"
                        :substats="$prepared['substats']"
                        :heading-tag="$headingTag"
                    />
                @endforeach
            </x-ui.dashboard-card-stack>
        @else
            @php($prepared = $prepareCard($entry, $small))
            <x-ui.dashboard-card
                :small="$prepared['small']"
                :title="$prepared['title']"
                :href="$prepared['href']"
                :value="$prepared['value']"
                :hint="$prepared['hint']"
                :icon="$prepared['icon']"
                :tone="$prepared['tone']"
                :active="$prepared['active']"
                :substats="$prepared['substats']"
                :heading-tag="$headingTag"
            />
        @endif
    @endforeach
</x-ui.dashboard-cards>
