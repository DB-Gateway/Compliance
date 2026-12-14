@props(['name', 'fallback' => null])

@php
    $iconView = preg_match('/\A[a-z0-9-]+\z/', (string) $name)
        ? 'gateway-ui::icons.'.$name
        : null;
    if (! $iconView || ! view()->exists($iconView)) {
        $iconView = $fallback && preg_match('/\A[a-z0-9-]+\z/', $fallback)
            ? 'gateway-ui::icons.'.$fallback
            : null;
    }
@endphp

@if ($iconView)
    @includeIf($iconView, ['attributes' => $attributes])
@endif
