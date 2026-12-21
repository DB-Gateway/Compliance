<div class="pl-permit-actions-row mt-4" :class="{ 'dd-editing-actions': editingSection === '{{ $section }}' }" data-dd-section-actions="{{ $section }}" x-show="!readOnlyDnd && (!isCompletedEntry || '{{ $section }}' === 'lease-details')">
    <div class="pl-permit-actions-end">
        <x-ui.button type="button" size="md" variant="secondary" x-cloak
            x-show="!(leaseDirectoryView && '{{ $section }}' === 'lease-details') && (('{{ $section }}' === 'lease-details' && lease.lease_source !== 'existing' && lease.is_shared && !sharedLeaseEditing) || (!isCompletedEntry && editingSection !== '{{ $section }}' && isSectionLocked('{{ $section }}')))"
            x-bind:disabled="isSubmitting && !autosaveRequest"
            @click="'{{ $section }}' === 'lease-details' && lease.lease_source !== 'existing' && lease.is_shared && !sharedLeaseEditing ? requestSharedLeaseEdit() : requestSectionEdit('{{ $section }}')">
            <x-icons.pencil width="15" height="15" /> Edit
        </x-ui.button>
        <x-ui.button type="button" size="sm" variant="secondary" x-cloak
            x-show="editingSection === '{{ $section }}' && editSnapshot && dealerApplicationId"
            x-bind:disabled="isSubmitting" @click="requestDiscardSection()">Cancel</x-ui.button>
        <x-ui.button type="button" size="sm" x-cloak x-show="!isCompletedEntry && (!isSectionLocked('{{ $section }}') || editingSection === '{{ $section }}')"
            x-bind:disabled="isSubmitting || !isDirty || editingSection !== '{{ $section }}'" @click="saveEditingSection('{{ $section }}')">
            <span x-text="isSubmitting ? 'Saving…' : (dealerApplicationId ? 'Save Changes' : 'Save')">Save</span>
        </x-ui.button>
    </div>
</div>
