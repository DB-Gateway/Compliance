@props(['label' => 'Loading documents'])
<div {{ $attributes->class('gw-loading-rows') }} role="status" x-cloak>
    <span class="sr-only">{{ $label }}</span>
    @for ($row = 0; $row < 3; $row++)
        <div aria-hidden="true"><i></i><span></span><span></span></div>
    @endfor
</div>
