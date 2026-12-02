<x-app-layout :page-title="$pageTitle">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title ui-page-header-title">{{ $pageTitle }}</h1>
    </x-slot:topbar-header>

    <x-ui.panel title="Preparation Requirements">
        <ul class="list-disc space-y-2 pl-5">
            @foreach ($requirements as $requirement)
                <li>{{ $requirement }}</li>
            @endforeach
        </ul>
    </x-ui.panel>
</x-app-layout>
