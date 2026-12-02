@props(['expanded' => null, 'initiallyOpen' => false, 'bodyClass' => null])

@if ($expanded !== null)
    <div {{ $attributes->class('ui-disclosure') }} x-bind:inert="!({{ $expanded }})" @unless($initiallyOpen) inert @endunless>
        <div @class([$bodyClass])>{{ $slot }}</div>
    </div>
@else
    {{ $slot }}
@endif
