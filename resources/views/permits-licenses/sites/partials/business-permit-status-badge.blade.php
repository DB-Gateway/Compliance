@php
    $visibleStatus = $lifecycleStatuses['business-permit'];
    $statusExpression = $lifecycleStatusExpression('business-permit', $visibleStatus);
@endphp

<span @isset($badgeId) id="{{ $badgeId }}" @endisset @class(['pl-permit-panel-badges', 'pl-permit-header-badges' => $inPanelHeader ?? false])
    data-business-permit-status="{{ $visibleStatus }}"
    :data-business-permit-status="{{ $statusExpression }}">
    @include('permits-licenses.sites.partials.lifecycle-status-badge', ['isBusinessPermit' => true])
</span>
