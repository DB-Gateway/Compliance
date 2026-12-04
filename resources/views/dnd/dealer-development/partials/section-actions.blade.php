<div class="pl-permit-actions-row mt-4" data-dd-section-actions="{{ $section }}">
    <div class="pl-permit-actions-end">
        <x-ui.button type="button" size="sm" variant="secondary" x-cloak
            x-show="savedCompleteSections.includes('{{ $section }}') && editingSection !== '{{ $section }}'"
            x-bind:disabled="isSubmitting || !dealerApplicationId || (editingSection && isDirty)"
            @click="beginSectionEdit('{{ $section }}')">
            <x-icons.pencil width="13" height="13" /> Edit
        </x-ui.button>
        <x-ui.button type="button" size="sm" variant="secondary" x-cloak
            x-show="editingSection === '{{ $section }}' && editSnapshot && dealerApplicationId"
            x-bind:disabled="isSubmitting" @click="cancelSectionEdit()">Cancel</x-ui.button>
        <x-ui.button type="button" size="sm" x-cloak x-show="!savedCompleteSections.includes('{{ $section }}') || editingSection === '{{ $section }}'"
            x-bind:disabled="isSubmitting || !isDirty || editingSection !== '{{ $section }}'" @click="saveEditingSection('{{ $section }}')">
            <span x-text="isSubmitting ? 'Saving…' : (dealerApplicationId ? 'Save Changes' : 'Save')">Save</span>
        </x-ui.button>
    </div>
</div>
