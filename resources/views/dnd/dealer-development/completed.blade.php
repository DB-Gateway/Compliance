<x-app-layout :page-title="$dossier['pageTitle']">
    <x-slot:topbar-header>
        <span class="gateway-topbar-title">Dealer Development</span>
    </x-slot:topbar-header>

    @include('dnd.dealer-development.partials.read-only-dossier')
</x-app-layout>
