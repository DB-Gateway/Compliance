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
    'active' => false,
    'statusKey' => 'status',
    'headingTag' => 'h2',
])

@php
    if ($substats === null && ($value === null || $pending !== null || $completed !== null)) {
        $substats = [];
        foreach (['pending' => $pending, 'completed' => $completed] as $state => $stat) {
            $substats[] = (is_array($stat) ? $stat : ['count' => $stat ?? 0]) + [
                'state' => $state,
                'label' => ucfirst($state),
                'href' => $href ? url()->query($href, [$statusKey => $state]) : null,
            ];
        }
    }
@endphp

<x-gateway-ui::dashboard-card
    :title="$title"
    :href="$href"
    :value="$value"
    :hint="$hint"
    :icon="$icon"
    :tone="$tone"
    :substats="$substats ?? []"
    :small="$small"
    :active="$active"
    :heading-tag="$headingTag"
    {{ $attributes }}
/>
