<x-app-layout>
    <x-slot:page-title>{{ $pageTitle }}</x-slot:page-title>

    @if (session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif

    @if (session('database_reset_error'))
        <x-ui.alert variant="error">{{ session('database_reset_error') }}</x-ui.alert>
    @elseif (session('database_reset_warning'))
        <x-ui.alert variant="warning">{{ session('database_reset_warning') }}</x-ui.alert>
    @endif
</x-app-layout>
