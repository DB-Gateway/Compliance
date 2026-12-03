<x-app-layout>
    <x-slot:page-title>{{ $pageTitle }}</x-slot:page-title>

    @isset($hasDealerDraft)
        <h1 class="sr-only">{{ $pageTitle }}</h1>
        @include('dnd.dashboard-workflow', $workflow)
    @endisset

    @if (session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif

    @if (session('database_reset_error'))
        <x-ui.alert variant="error">{{ session('database_reset_error') }}</x-ui.alert>
    @elseif (session('database_reset_warning'))
        <x-ui.alert variant="warning">{{ session('database_reset_warning') }}</x-ui.alert>
    @endif

    @isset($accountCounts)
        @include('admin.dashboard-overview')
    @endisset
</x-app-layout>
