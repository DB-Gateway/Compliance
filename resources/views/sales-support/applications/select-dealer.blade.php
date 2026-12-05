<x-app-layout page-title="Create LTO Application">
    <x-slot:topbar-header>
        <h1 class="gateway-topbar-title">Create LTO Application</h1>
    </x-slot:topbar-header>

    <div class="dd-index-page">
        <x-ui.panel title="Select a Dealership">
            <form method="GET" action="{{ route('sales-support.applications.create') }}" class="grid max-w-2xl gap-4">
                <x-ui.field label="Dealership" for="lto-dealer" hint="Only dealerships with an approved Business Plan upload are available." required>
                    <x-ui.select id="lto-dealer" name="dealer" required aria-describedby="lto-dealer-hint">
                        <option value="">Select a dealership</option>
                        @foreach ($dealers as $dealer)
                            <option value="{{ $dealer->reference_code }}">
                                {{ $dealer->site->operating_name }} · {{ $dealer->reference_code }}
                            </option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button variant="primary" size="sm">Open Application</x-ui.button>
                    <x-ui.button :href="route('sales-support.applications.index')" variant="secondary" size="sm">Cancel</x-ui.button>
                </div>
            </form>
        </x-ui.panel>
    </div>
</x-app-layout>
