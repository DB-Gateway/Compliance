@props(['title', 'href', 'value' => null, 'icon' => 'inbox', 'tone' => 'request', 'substats' => [], 'small' => false])
@php
    $normalize = static function (array $params): array {
        $params = \Illuminate\Support\Arr::only($params, ['ticket_type', 'activity', 'stage']);
        $params = array_filter($params, static fn ($value) => $value !== 'all' && $value !== null && $value !== '');
        ksort($params);

        return $params;
    };
    $current = $normalize(request()->query());
    $preserved = \App\Services\TicketListFilters::from(request());
    $resolve = static function (string $url, bool $ignoreStage = true) use ($normalize, $current, $preserved): array {
        $params = [];
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $params);
        $target = $normalize($params);
        $active = $target === $current && (! $ignoreStage || ! request()->filled('stage'));

        $resetRoute = request()->routeIs('admin.dashboard') ? 'admin.dashboard' : 'dashboard';

        return ['active' => $active, 'href' => route($resetRoute, $active && $target !== [] ? $preserved : $params + $preserved)];
    };
    $card = $resolve($href);
    $stats = [];
    foreach ($substats as $stat) {
        $resolvedStat = $resolve($stat['href']);
        if (! empty($stat['children'])) {
            $children = [];
            $childActive = false;
            foreach ($stat['children'] as $child) {
                $resolvedChild = $resolve($child['href'], false);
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
@endphp
<x-ui.dashboard-card :title="$title" :href="$card['href']" :active="$card['active']" :value="$value" :icon="$icon" :tone="$tone" :substats="$stats" :small="$small" {{ $attributes }} />
