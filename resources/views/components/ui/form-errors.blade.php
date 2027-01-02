@props([
    'bag' => 'default',
    'title' => null,
    'variant' => 'error',
    'toast' => false,
])

@php
    $errorBag = $errors->getBag($bag);
@endphp

@if ($errorBag->any())
    @if ($toast)
        <x-ui.toast variant="error" :title="$title ?? 'Action Could Not Be Completed'" :messages="$errorBag->all()" :duration="0" {{ $attributes }} />
    @else
        <x-ui.alert :variant="$variant" :title="$title" :messages="$errorBag->all()" {{ $attributes }} />
    @endif
@endif
