<x-ui.dialog id="removeCompaniesDialog" x-ref="removeCompaniesDialog" title="Remove Companies"
    description="Select unused companies to deactivate. Their records will be kept."
    :dismissible="false" x-on:cancel="if (isSavingCompany) $event.preventDefault()">
    <ul class="max-h-[42vh] overflow-y-auto divide-y divide-slate-200 rounded-lg border border-slate-200">
        <template x-for="item in companies" :key="item.id">
            <li>
                <label class="flex items-center gap-3 p-3 text-sm hover:bg-slate-50">
                    <input type="checkbox" class="ui-checkbox" x-model="companyRemovalIds" :value="item.id"
                        :disabled="isSavingCompany || item.inUse || String(item.id) === String(companyId)">
                    <span class="flex-1 font-semibold" x-text="item.name"></span>
                    <span class="text-xs text-slate-500" x-show="item.inUse || String(item.id) === String(companyId)"
                        x-text="item.inUse ? 'In use' : 'Current'"></span>
                </label>
            </li>
        </template>
        <li class="p-4 text-sm" x-show="!companies.length">No active companies.</li>
    </ul>
    <p class="ui-field-error" role="alert" x-show="companyRemovalError" x-text="companyRemovalError"></p>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-bind:disabled="isSavingCompany">Cancel</x-ui.button>
        <x-ui.button type="button" variant="danger" x-bind:disabled="isSavingCompany || !companyRemovalIds.length"
            x-bind:aria-busy="isSavingCompany" x-on:click="removeCompanies()">
            Remove selected (<span x-text="companyRemovalIds.length"></span>)
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
