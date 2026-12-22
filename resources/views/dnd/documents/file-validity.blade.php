@if ($expiry = $file['expiry'] ?? null)
    @php
        $expired = $expiry->lt($today);
        $dueToday = $expiry->eq($today);
        $interval = $today->diff($expiry);
        $remaining = collect(['year' => $interval->y, 'month' => $interval->m, 'day' => $interval->d])
            ->filter()
            ->map(fn (int $value, string $unit) => $value.' '.Str::plural($unit, $value))
            ->implode(', ');
    @endphp
    <x-ui.badge size="sm" :variant="$expired ? 'danger' : ($dueToday ? 'in-progress' : 'success')"
        :title="($expired ? 'Expired ' : 'Valid until ').$expiry->format('M j, Y')">
        {{ $expired ? 'Expired' : ($dueToday ? 'Expires today' : $remaining.' left') }}
    </x-ui.badge>
@endif
