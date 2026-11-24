@props([
    'kind' => 'Request',
    'id' => null,
    'eyebrow' => null,
    'title' => null,
    'intro' => null,
    'reference' => '',
    'assignedTo' => null,
    'steps' => [],
    'listUrl' => '#',
    'listLabel' => null,
    'viewUrl' => '#',
    'viewLabel' => null,
    'closeLabel' => null,
])

@php
    $resolvedTitle = $title ?? ($kind === 'Approval' ? 'Approval recorded' : $kind.' Submitted Successfully');
    $resolvedIntro = $intro ?? ($kind === 'Approval'
        ? 'Your approval and digital signature have been recorded.'
        : 'Your '.strtolower($kind).' has been submitted to IT for review.');
    $toastId = $id ?? ($kind === 'Approval' ? 'approval-success-toast' : 'submission-success-toast');
    $dismissLabel = $kind === 'Approval' ? 'Dismiss approval notification' : 'Dismiss submission notification';
@endphp

<x-ui.toast
    :id="$toastId"
    :title="$resolvedTitle"
    :reference="$reference"
    :dismiss-label="$dismissLabel"
>
    @if ($assignedTo !== null)
        Assigned to: <strong>{{ filled($assignedTo) ? $assignedTo : 'Unassigned' }}</strong>
    @elseif (filled($resolvedIntro))
        {{ $resolvedIntro }}
    @endif
</x-ui.toast>
