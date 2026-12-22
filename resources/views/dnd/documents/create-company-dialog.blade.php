<x-ui.dialog id="dnd-directory-create-company" x-ref="createCompany" title="Create Company" size="md" variant="info"
    :open="$errors->has('name') || $errors->has('address')">
    <x-slot:icon><x-icons.building-2 width="19" height="19" /></x-slot:icon>

    <form id="dnd-directory-create-company-form" method="post" action="{{ route('dnd.documents.companies.store') }}" class="grid gap-3.5">
        @csrf
        <x-ui.field label="Company Name" for="dnd-directory-company-name" name="name" required>
            <x-ui.input id="dnd-directory-company-name" name="name" :value="old('name')" maxlength="200" required autofocus />
        </x-ui.field>
        <x-ui.field label="Registered Corporate Address" for="dnd-directory-company-address" name="address" required>
            <textarea id="dnd-directory-company-address" name="address" class="ui-textarea" rows="3" maxlength="1000"
                @if ($errors->has('address')) aria-invalid="true" @endif required>{{ old('address') }}</textarea>
        </x-ui.field>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" @click="$refs.createCompany.close()">Cancel</x-ui.button>
        <x-ui.button form="dnd-directory-create-company-form">Create Company</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
