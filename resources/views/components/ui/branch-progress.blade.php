@props(['progress', 'label', 'pendingIsCurrent' => false])

<div class="branch-progress" aria-label="{{ $label }}">
    @foreach ($progress as $section => $state)
        <div @class(['branch-progress-step', 'is-done' => $state === 'Completed', 'is-current' => in_array($state, ['Current', 'In Progress'], true) || ($pendingIsCurrent && $state === 'Pending')])>
            <span class="branch-progress-label"><i aria-hidden="true"></i>{{ $section }}</span>
            <span class="branch-progress-state">{{ $state }}</span>
        </div>
    @endforeach
</div>
