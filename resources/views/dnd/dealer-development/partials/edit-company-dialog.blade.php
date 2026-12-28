<x-ui.dialog
    id="editCompanyDialog"
    x-ref="editCompanyDialog"
    class="dd-manage-dialog"
    aria-labelledby="editCompanyDialog-title"
    aria-describedby="editCompanyDialog-description"
    size="lg"
    :dismissible="false"
    x-on:cancel="if (companyEdit.id) { $event.preventDefault(); if (!isSavingCompany) returnToDirectory() }"
>
    <x-slot:icon>
        <x-icons.building-2 width="18" height="18" />
    </x-slot:icon>

    <x-slot:header>
        <h2 id="editCompanyDialog-title" class="ui-dialog-title">Manage Companies</h2>
        <p id="editCompanyDialog-description" class="ui-dialog-description">
            Register new companies, rename or update details, or remove unused entries. Companies in use are locked from deletion.
        </p>
    </x-slot:header>

    {{-- Pinned Composer (Directory Mode) --}}
    <div class="dd-manage-composer" x-show="!companyEdit.id">
        <form id="directory-new-company-form" class="grid gap-2.5" @submit.prevent="saveDirectoryNewCompany()" novalidate>
            <div class="grid gap-2.5">
                <div class="ui-field">
                    <label for="dir_new_company_name" class="text-xs font-semibold text-[var(--ui-ink-strong)]">
                        <span>New company name</span>
                    </label>
                    <x-ui.input id="dir_new_company_name" x-ref="dirNewCompanyName" class="bg-[var(--ui-surface)]"
                        placeholder="e.g., Example Automotive Corp." x-model="newCompanyName"
                        @input="newCompanyError = ''; directoryNotice = ''" x-bind:aria-invalid="newCompanyError ? 'true' : null"
                        maxlength="200" autocomplete="off" />
                    <p class="ui-field-error" role="alert" x-show="newCompanyError" x-text="newCompanyError" x-cloak></p>
                </div>
                <div class="ui-field">
                    <label for="dir_new_company_address" class="text-xs font-semibold text-[var(--ui-ink-strong)]">
                        <span>Registered corporate address</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <x-ui.input id="dir_new_company_address" class="min-w-0 flex-1 bg-[var(--ui-surface)]"
                            placeholder="e.g., 123 Main Street, Makati City" x-model="newCompanyAddress"
                            @input="newCompanyAddressError = ''; directoryNotice = ''" x-bind:aria-invalid="newCompanyAddressError ? 'true' : null"
                            maxlength="1000" autocomplete="off" />
                        <x-ui.button type="submit" variant="primary" size="sm" class="shrink-0"
                            x-bind:aria-busy="isSavingCompany"
                            x-bind:disabled="isSavingCompany || newCompanyName.trim() === '' || newCompanyAddress.trim() === ''">
                            <x-slot:icon><x-icons.plus width="14" height="14" /></x-slot:icon>
                            <span x-text="isSavingCompany ? 'Adding…' : 'Add'">Add</span>
                        </x-ui.button>
                    </div>
                    <p class="ui-field-error" role="alert" x-show="newCompanyAddressError" x-text="newCompanyAddressError" x-cloak></p>
                </div>
            </div>
        </form>
    </div>

    {{-- Single Scrollable Area --}}
    <div class="dd-manage-scroll">
        <div
            class="mb-3 flex items-center gap-2 rounded-[var(--ui-radius-md)] border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800"
            role="status"
            aria-live="polite"
            x-show="directoryNotice !== '' && !companyEdit.id"
            x-cloak
        >
            <x-icons.circle-check width="14" height="14" class="shrink-0 text-emerald-600" aria-hidden="true" />
            <span x-text="directoryNotice"></span>
        </div>

        <p class="ui-field-error mb-3" role="alert" x-show="companyRemovalError && !companyEdit.id" x-text="companyRemovalError" x-cloak></p>

        {{-- Unified Company List --}}
        <div x-show="!companyEdit.id" class="overflow-hidden rounded-[var(--ui-radius-md)] border border-[var(--ui-border)] bg-[var(--ui-surface)]">
            <ul class="divide-y divide-[var(--ui-divider)]">
                <template x-for="company in directoryCompanies" :key="company.id">
                    <li class="px-3.5 py-2.5 transition-colors hover:bg-[var(--ui-surface-subtle)]/50">
                        {{-- Inline Delete Confirmation --}}
                        <template x-if="String(confirmingDeleteCompanyId) === String(company.id)">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[var(--ui-radius-sm)] bg-red-50 px-3 py-1.5">
                                <span class="text-xs font-medium text-red-800">
                                    Remove <strong x-text="company.name"></strong> from active companies?
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <x-ui.button type="button" size="sm" variant="secondary"
                                        x-bind:disabled="isSavingCompany" @click="confirmingDeleteCompanyId = ''">
                                        Cancel
                                    </x-ui.button>
                                    <x-ui.button type="button" size="sm" variant="danger"
                                        x-bind:disabled="isSavingCompany" @click="removeCompanyIds([company.id])">
                                        <span x-text="isSavingCompany ? 'Removing…' : 'Remove'">Remove</span>
                                    </x-ui.button>
                                </div>
                            </div>
                        </template>

                        {{-- Standard Row --}}
                        <template x-if="String(confirmingDeleteCompanyId) !== String(company.id)">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 flex-1 items-start gap-2.5">
                                    <input
                                        type="checkbox"
                                        class="mt-1 rounded border-slate-400"
                                        :value="company.id"
                                        x-model="companyRemovalIds"
                                        :disabled="isSavingCompany || company.inUse || String(company.id) === String(companyId)"
                                        :aria-label="'Select ' + company.name + ' to remove'"
                                        @change="companyRemovalError = ''"
                                    >
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-sm font-semibold text-[var(--ui-ink-strong)]" x-text="company.name"></span>
                                            <x-ui.badge variant="info" size="sm" x-show="String(company.id) === String(companyId)" x-cloak>Current</x-ui.badge>
                                            <x-ui.badge variant="in-progress" size="sm" x-show="company.inUse && String(company.id) !== String(companyId)" x-cloak>In use</x-ui.badge>
                                        </div>
                                        <p class="mt-0.5 text-xs text-[var(--ui-ink-muted)]" x-text="company.address || 'No registered address'"></p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" class="dd-manage-row-btn"
                                        :aria-label="'Edit ' + company.name" :disabled="isSavingCompany"
                                        @click="editDirectoryCompany(company)">
                                        <x-icons.pencil width="13" height="13" aria-hidden="true" />
                                        <span>Edit</span>
                                    </button>
                                    <button type="button" class="dd-manage-row-btn is-danger"
                                        :disabled="isSavingCompany || company.inUse || String(company.id) === String(companyId)"
                                        :title="(company.inUse || String(company.id) === String(companyId)) ? 'Company is currently in use and cannot be removed' : 'Remove company'"
                                        :aria-label="'Remove ' + company.name"
                                        @click="confirmingDeleteCompanyId = company.id; companyRemovalError = ''">
                                        <x-icons.trash-2 width="13" height="13" aria-hidden="true" />
                                        <span>Remove</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </li>
                </template>
                <li class="px-4 py-8 text-center text-xs text-[var(--ui-ink-muted)]" x-show="!directoryCompanies.length">
                    No companies registered yet.
                </li>
            </ul>
        </div>

        {{-- Edit Company Subview --}}
        <form x-show="companyEdit.id" x-cloak id="edit-company-form" class="grid gap-4" x-on:submit.prevent="saveEditedCompany()">
            <p class="rounded-[var(--ui-radius-md)] border border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] px-3.5 py-2.5 text-xs text-[var(--ui-ink-muted)]">
                Updates apply across every dealer record linked to this company.
            </p>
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
    </div>

    <x-slot:footer>
        <div class="mr-auto flex items-center gap-2" x-show="!companyEdit.id">
            <x-ui.button type="button" variant="danger" size="sm"
                x-show="companyRemovalIds.length > 0" x-cloak
                x-bind:disabled="isSavingCompany" x-bind:aria-busy="isSavingCompany"
                @click="removeCompanies()">
                <x-slot:icon><x-icons.trash-2 width="13" height="13" /></x-slot:icon>
                <span x-text="isSavingCompany ? 'Removing…' : `Remove selected (${companyRemovalIds.length})`">Remove selected</span>
            </x-ui.button>
        </div>
        <x-ui.button type="button" variant="secondary" data-dialog-close x-show="!companyEdit.id" x-bind:disabled="isSavingCompany">Cancel</x-ui.button>
        <x-ui.button type="button" variant="primary" x-show="!companyEdit.id" x-bind:disabled="isSavingCompany" @click="saveAndCloseCompanyDirectory()">Save</x-ui.button>
        <x-ui.button type="button" variant="secondary" x-show="companyEdit.id" x-on:click="returnToDirectory()" x-bind:disabled="isSavingCompany">Cancel</x-ui.button>
        <x-ui.button x-show="companyEdit.id" form="edit-company-form" x-bind:aria-busy="isSavingCompany" x-bind:disabled="isSavingCompany">
            <span x-text="isSavingCompany ? 'Saving…' : 'Save'">Save</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
