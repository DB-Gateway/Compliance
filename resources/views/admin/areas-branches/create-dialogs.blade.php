@php
    $areaErrors = $errors->getBag('areaCreation');
    $brandErrors = $errors->getBag('brandCreation');
    $branchErrors = $errors->getBag('branchCreation');
    $oldValues = array_filter(session()->getOldInput(), fn ($value) => is_scalar($value) || $value === null);
    $areaValues = $areaErrors->any() ? $oldValues : [];
    $brandValues = $brandErrors->any() ? $oldValues : [];
@endphp

<x-ui.dialog id="add-area" title="Add Area" size="sm" :open="$areaErrors->any()">
    <form id="add-area-form" method="POST" action="{{ route('admin.areas.store') }}" class="grid gap-4">
        @csrf
        <x-ui.field label="Area Name" for="new-area-name" name="name" error-bag="areaCreation" :required="true">
            <x-ui.input id="new-area-name" name="name" :value="$areaValues['name'] ?? ''" error-bag="areaCreation" maxlength="100" required autofocus />
        </x-ui.field>
        <x-ui.field label="Area Code" for="new-area-code" name="code" error-bag="areaCreation" :required="true">
            <x-ui.input id="new-area-code" name="code" :value="$areaValues['code'] ?? ''" error-bag="areaCreation" maxlength="30" required />
        </x-ui.field>
        <x-ui.field label="Description" for="new-area-description" name="description" error-bag="areaCreation">
            <x-ui.textarea id="new-area-description" name="description" error-bag="areaCreation" maxlength="500" rows="3">{{ $areaValues['description'] ?? '' }}</x-ui.textarea>
        </x-ui.field>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button form="add-area-form">Add Area</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

<x-ui.dialog id="add-brand" title="Add Brand" size="sm" :open="$brandErrors->any()">
    <form id="add-brand-form" method="POST" action="{{ route('admin.brands.store') }}" class="grid gap-4">
        @csrf
        <x-ui.field label="Brand Name" for="new-brand-name" name="name" error-bag="brandCreation" :required="true">
            <x-ui.input id="new-brand-name" name="name" :value="$brandValues['name'] ?? ''" error-bag="brandCreation" maxlength="100" required autofocus />
        </x-ui.field>
        <x-ui.field label="Brand Code" for="new-brand-code" name="code" error-bag="brandCreation" :required="true">
            <x-ui.input id="new-brand-code" name="code" :value="$brandValues['code'] ?? ''" error-bag="brandCreation" maxlength="30" required />
        </x-ui.field>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button form="add-brand-form">Add Brand</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

@if ($canAddBranch)
    <x-ui.dialog id="add-branch" title="Add Branch" size="lg" :open="$branchErrors->any()">
        <form id="add-branch-form" method="POST" action="{{ route('admin.branches.store') }}">
            @csrf
            @include('admin.areas-branches.branch-fields', [
                'fieldPrefix' => 'new-branch',
                'fieldErrorBag' => 'branchCreation',
                'editingBranch' => false,
                'branchValues' => $branchErrors->any() ? $oldValues : [],
                'selectedBrandIds' => $branchErrors->any() ? (array) old('brand_ids', []) : [],
            ])
        </form>
        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
            <x-ui.button form="add-branch-form">Add Branch</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
@endif
