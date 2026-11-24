@props([
    'id',
    'title' => 'Confirm Action',
    'eyebrow' => 'CONFIRMATION',
    'message' => 'Are you sure you want to proceed?',
    'action' => null,
    'method' => 'POST',
    'confirmLabel' => 'Confirm',
    'cancelLabel' => 'Cancel',
    'variant' => 'danger',
    'open' => false,
])

<x-ui.dialog :id="$id" :title="$title" :eyebrow="$eyebrow" size="sm" :open="$open" {{ $attributes }}>
    <p style="margin: 0; color: var(--ui-ink);">{{ $message }}</p>

    {{ $slot }}

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>{{ $cancelLabel }}</x-ui.button>

        @if ($action)
            <form method="POST" action="{{ $action }}" style="margin: 0; display: inline-flex;">
                @csrf
                @if (! in_array(strtoupper($method), ['GET', 'POST'], true))
                    @method($method)
                @endif
                <x-ui.button type="submit" :variant="$variant">{{ $confirmLabel }}</x-ui.button>
            </form>
        @else
            <x-ui.button type="submit" :variant="$variant">{{ $confirmLabel }}</x-ui.button>
        @endif
    </x-slot:footer>
</x-ui.dialog>
