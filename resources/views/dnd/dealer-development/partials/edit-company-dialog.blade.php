<x-ui.dialog id="editCompanyDialog" x-ref="editCompanyDialog" title="Modify Companies" size="lg"
    :dismissible="false" x-on:cancel="if (companyEdit.id) { $event.preventDefault(); if (!isSavingCompany) returnToDirectory() }">
    <div class="grid gap-3" x-show="!companyEdit.id">
        <x-ui.input type="search" x-ref="directorySearch" x-model="directoryQuery" autofocus
            placeholder="Search by company name or address" aria-label="Search companies" x-on:input="directoryNotice = ''" />
        <div class="flex items-center justify-between gap-3 text-xs" role="status">
            <span class="text-slate-500" x-text="directoryCompanies.length + (directoryCompanies.length === 1 ? ' company' : ' companies')"></span>
            <span class="font-semibold text-green-700" x-text="directoryNotice"></span>
        </div>
        <ul class="max-h-[42vh] overflow-y-auto divide-y divide-slate-200 rounded-lg border border-slate-200">
            <template x-for="company in directoryCompanies" :key="company.id">
                <li class="flex items-center justify-between gap-4 p-3 hover:bg-slate-50">
                    <div class="min-w-0 break-words">
                        <div class="text-sm font-semibold">
                            <span x-text="company.name"></span>
                            <span class="ml-1 text-xs text-blue-700" x-show="String(company.id) === String(companyId)">Current</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500" x-text="company.address || 'No registered address'"></p>
                    </div>
                    <x-ui.button type="button" variant="secondary" size="sm" x-on:click="editDirectoryCompany(company)"
                        x-bind:aria-label="'Edit ' + company.name">
                        <x-slot:icon><x-icons.pencil width="14" height="14" /></x-slot:icon>
                        Edit
                    </x-ui.button>
                </li>
            </template>
            <li class="p-6 text-center text-sm text-slate-500" x-show="!directoryCompanies.length"
                x-text="directoryQuery.trim() ? 'No matches. Try another name or address.' : 'No companies available.'"></li>
        </ul>
    </div>
    <form x-show="companyEdit.id" x-cloak id="edit-company-form" class="grid gap-4" x-on:submit.prevent="saveEditedCompany()">
        <p class="text-sm text-slate-600">Changes apply to every dealer linked to this company.</p>
        <x-ui.field label="Company Name" for="edit_company_name" required>
            <x-ui.input id="edit_company_name" x-model="companyEdit.name" x-on:input="companyEdit.errors.name = ''"
                x-bind:readonly="isSavingCompany"
                x-bind:aria-invalid="companyEdit.errors.name ? 'true' : null"
                aria-describedby="edit_company_name_error" autocomplete="organization" maxlength="200" x-ref="companyEditName" required />
            <p id="edit_company_name_error" class="ui-field-error" role="alert"
                x-show="companyEdit.errors.name" x-text="companyEdit.errors.name" x-cloak></p>
        </x-ui.field>

        <x-ui.field label="Registered Corporate Address" for="edit_company_address" required>
            <x-ui.textarea id="edit_company_address" rows="3" x-model="companyEdit.address" x-on:input="companyEdit.errors.address = ''"
                x-bind:readonly="isSavingCompany"
                x-bind:aria-invalid="companyEdit.errors.address ? 'true' : null"
                aria-describedby="edit_company_address_error" maxlength="1000" required />
            <p id="edit_company_address_error" class="ui-field-error" role="alert"
                x-show="companyEdit.errors.address" x-text="companyEdit.errors.address" x-cloak></p>
        </x-ui.field>

        <p class="ui-field-error" role="alert" x-show="companyEdit.errors.general" x-text="companyEdit.errors.general" x-cloak></p>
    </form>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-show="!companyEdit.id">Close</x-ui.button>
        <x-ui.button type="button" variant="secondary" x-show="companyEdit.id" x-on:click="returnToDirectory()" x-bind:disabled="isSavingCompany">Cancel</x-ui.button>
        <x-ui.button x-show="companyEdit.id" form="edit-company-form" x-bind:aria-busy="isSavingCompany" x-bind:disabled="isSavingCompany">
            <x-slot:icon><x-icons.save width="15" height="15" /></x-slot:icon>
            <span x-text="isSavingCompany ? 'Saving…' : 'Save Changes'">Save Changes</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
