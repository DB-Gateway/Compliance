<x-app-layout>
    <x-ui.page-header title="Edit Branch" eyebrow="Branch Master Data">
        <x-slot:actions>
            <x-ui.button :href="route('admin.branches.show', $branch)" variant="secondary">Back to Branch</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel>
        @php $oldValues = array_filter(session()->getOldInput(), fn ($value) => is_scalar($value) || $value === null); @endphp
        <form method="POST" action="{{ route('admin.branches.update', $branch) }}">
            @csrf
            @method('PUT')

            @include('admin.areas-branches.branch-fields', [
                'fieldPrefix' => 'edit-branch',
                'fieldErrorBag' => 'default',
                'editingBranch' => true,
                'branchValues' => array_replace($branch->getAttributes(), $oldValues),
                'selectedBrandIds' => $errors->any() ? (array) old('brand_ids', []) : $branch->brands->modelKeys(),
            ])

            <div class="ui-sticky-section-actions mt-5">
                <x-ui.button :href="route('admin.branches.show', $branch)" variant="secondary" size="sm">Cancel</x-ui.button>
                <x-ui.button size="sm">Save Changes</x-ui.button>
            </div>
        </form>
    </x-ui.panel>
</x-app-layout>
