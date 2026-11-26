<x-app-layout :page-title="$pageTitle">
    <x-ui.page-header eyebrow="USER MANAGEMENT" title="Edit User">
        <x-slot:actions>
            @unless ($managedUser->is(auth()->user()))
                <form method="POST" action="{{ route('admin.users.reset-password', $managedUser) }}"
                    data-confirm-message="Generate a new temporary password for {{ $managedUser->name }}?"
                    onsubmit="return confirm(this.dataset.confirmMessage)">
                    @csrf
                    <x-ui.button variant="secondary">
                        <x-slot:icon><x-icons.lock-keyhole /></x-slot:icon>
                        Reset Password
                    </x-ui.button>
                </form>
            @endunless
            <x-ui.button :href="route('admin.users.index')" variant="secondary">Back to Users</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel class="mt-4">
        @if ($errors->getBag('default')->any())
            <x-ui.alert variant="error" title="Please correct the following" :messages="$errors->getBag('default')->all()" class="mb-4" />
        @endif

        <form method="POST" action="{{ route('admin.users.update', $managedUser) }}" data-user-form>
            @csrf
            @method('PUT')

            @include('admin.users.form-fields', ['errorBag' => 'default'])

            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <x-ui.button :href="route('admin.users.index')" variant="secondary">Cancel</x-ui.button>
                <x-ui.button>Save Changes</x-ui.button>
            </div>
        </form>
    </x-ui.panel>
</x-app-layout>
