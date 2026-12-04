@php
    $visibleStatus = $recordedBusinessPermitStatus !== 'issued' && ! $evaluation['ready_for_business_permit']
        ? 'locked'
        : $recordedBusinessPermitStatus;
    $badges = [
        'locked' => ['label' => 'Locked', 'variant' => 'neutral', 'icon' => 'lock-keyhole'],
        'not-started' => ['label' => 'Not Started', 'variant' => 'neutral', 'icon' => null],
        'pending' => ['label' => 'Pending', 'variant' => 'in-progress', 'icon' => 'clock'],
        'issued' => ['label' => 'Issued', 'variant' => 'resolved', 'icon' => null],
    ];
@endphp

<span @isset($badgeId) id="{{ $badgeId }}" @endisset class="pl-permit-panel-badges"
    data-business-permit-status="{{ $visibleStatus }}"
    :data-business-permit-status="businessPermitStatus(@js($recordedBusinessPermitStatus))">
    @foreach ($badges as $status => $badge)
        <span x-show="businessPermitStatus(@js($recordedBusinessPermitStatus)) === @js($status)"
            @if ($status !== $visibleStatus) x-cloak @endif>
            <x-ui.badge :variant="$badge['variant']" size="sm" :dot="$status === 'issued'">
                @if ($badge['icon'])
                    <x-dynamic-component :component="'icons.'.$badge['icon']" width="12" height="12" aria-hidden="true" />
                @endif
                {{ $badge['label'] }}
            </x-ui.badge>
        </span>
    @endforeach
</span>
