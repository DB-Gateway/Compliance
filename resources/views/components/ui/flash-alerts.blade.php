@props([
    'id' => null,
    'dismissible' => true,
    'toast' => true,
    'successKey' => 'success',
    'statusLabels' => [],
    'extraSuccess' => null,
])

@php
    $statusValue = session('status');
    $statusMessage = is_string($statusValue) && isset($statusLabels[$statusValue])
        ? $statusLabels[$statusValue]
        : null;

    $items = collect([
        ['variant' => 'success', 'message' => session($successKey) ?? $extraSuccess],
        ['variant' => 'success', 'message' => $statusMessage],
        ['variant' => 'warning', 'message' => session('warning')],
        ['variant' => 'error', 'message' => session('error')],
    ])->filter(fn (array $item): bool => filled($item['message']))->values();
@endphp

@foreach ($items as $index => $item)
    @php
        $itemId = $id ? ($items->count() > 1 ? "{$id}-{$index}" : $id) : null;
    @endphp
    <x-ui.toast
        :id="$itemId"
        :variant="$item['variant']"
        :duration="$item['variant'] === 'error' ? 0 : ($item['variant'] === 'warning' ? 8000 : 5000)"
        :dismissible="$dismissible"
        {{ $attributes->except('id') }}
    >{{ $item['message'] }}</x-ui.toast>
@endforeach
