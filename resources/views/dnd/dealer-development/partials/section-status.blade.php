<span x-show="{{ $complete }}" x-cloak>
    <x-ui.badge variant="resolved" size="sm" :dot="true">Completed</x-ui.badge>
</span>
<span x-show="!{{ $complete }} && {{ $started }}" x-cloak>
    <x-ui.badge variant="in-progress" size="sm" :dot="true">In Progress</x-ui.badge>
</span>
<span x-show="!{{ $complete }} && !{{ $started }}" x-cloak>
    <x-ui.badge variant="pending" size="sm" :dot="true">Pending</x-ui.badge>
</span>
