@props([
    'title',
    'href' => null,
    'value' => null,
    'hint' => null,
    'icon' => 'inbox',
    'tone' => 'request',
    'substats' => null,
    'pending' => null,
    'completed' => null,
    'small' => false,
    'route' => null,
    'filterKeys' => ['type', 'status', 'stage'],
    'preserve' => null,
    'statusKey' => 'status',
    'headingTag' => 'h2',
])

@php
    $managedKeys = array_values(array_unique(array_merge($filterKeys, [$statusKey])));
    $normalize = static function (array $params) use ($managedKeys): array {
        $params = \Illuminate\Support\Arr::only($params, $managedKeys);
        $params = array_filter($params, static fn ($item) => $item !== 'all' && $item !== null && $item !== '');
        ksort($params);

        return $params;
    };

    $current = $normalize(request()->query());
    $preserved = array_filter(
        $preserve ?? \App\Services\ListFilters::from(request()),
        static fn ($item) => $item !== null && $item !== ''
    );
    $resetRoute = $route ?? (request()->route()?->getName() ?: (request()->routeIs('admin.dashboard') ? 'admin.dashboard' : 'dashboard'));

    $resolve = static function (?string $url, bool $ignoreStage = true) use ($normalize, $current, $preserved, $resetRoute): array {
        if ($url === null || $url === '') {
            return ['active' => false, 'href' => null];
        }

        $params = [];
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $params);
        $target = $normalize($params);
        $active = $target === $current && (! $ignoreStage || ! request()->filled('stage'));

        return [
            'active' => $active,
            'href' => route($resetRoute, $active && $target !== [] ? $preserved : $params + $preserved),
        ];
    };

    $baseParams = [];
    if ($href !== null && $href !== '') {
        parse_str(parse_url($href, PHP_URL_QUERY) ?? '', $baseParams);
    }

    $buildDefaultStat = static function (array|int|string $stat, string $state, string $label) use ($baseParams, $href, $resetRoute, $statusKey): array {
        if (! is_array($stat)) {
            $stat = ['count' => $stat];
        }

        if (! array_key_exists('href', $stat) && $href !== null && $href !== '') {
            $stat['href'] = route($resetRoute, array_merge($baseParams, [$statusKey => $state]));
        }

        return array_merge([
            'state' => $state,
            'label' => $label,
            'count' => 0,
        ], $stat);
    };

    $card = $resolve($href);
    $rawSubstats = $substats;
    if ($rawSubstats === null && ($value === null || $pending !== null || $completed !== null)) {
        $rawSubstats = [
            $buildDefaultStat($pending ?? 0, 'pending', 'Pending'),
            $buildDefaultStat($completed ?? 0, 'completed', 'Completed'),
        ];
    }

    $stats = null;
    if ($rawSubstats !== null) {
        $stats = [];
        foreach ($rawSubstats as $stat) {
            if (! is_array($stat)) {
                $stat = ['count' => $stat];
            }

            $resolvedStat = $resolve($stat['href'] ?? null);
            if (! empty($stat['children'])) {
                $children = [];
                $childActive = false;
                foreach ($stat['children'] as $child) {
                    $resolvedChild = $resolve($child['href'] ?? null, false);
                    if ($resolvedChild['active']) {
                        $childActive = true;
                    }
                    $children[] = array_merge($child, $resolvedChild);
                }
                $stat['children'] = $children;
                if ($childActive) {
                    $resolvedStat['active'] = true;
                }
            }
            $stats[] = array_merge($stat, $resolvedStat);
        }
    }
@endphp

<x-ui.dashboard-card
    :title="$title"
    :href="$card['href']"
    :active="$card['active']"
    :value="$value"
    :hint="$hint"
    :icon="$icon"
    :tone="$tone"
    :substats="$stats"
    :small="$small"
    :heading-tag="$headingTag"
    {{ $attributes }}
/>
