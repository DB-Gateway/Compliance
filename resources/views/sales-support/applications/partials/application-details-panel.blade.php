<x-ui.panel
    variant="dossier"
    id="section-application-details"
    class="dd-section-panel"
    x-bind:class="sectionPanelClasses('application-details')"
    @focusin="activeLifecycleStep = 'application-details'"
    title="Application Details"
    title-id="application-details-heading"
>
    <x-slot:icon>
        <x-icons.file-text width="18" height="18" />
    </x-slot:icon>

    <x-slot:actions>
        <span class="ui-badge ui-badge-sm" :class="stepBadgeClass(applicationDetailsStepStatus)">
            <span class="ui-badge-dot" aria-hidden="true"></span>
            <span x-text="applicationDetailsStepStatus === 'completed' ? 'Completed' : (applicationDetailsStepStatus === 'incomplete' ? 'In Progress' : 'Pending')">Pending</span>
        </span>
    </x-slot:actions>

    <div class="dd-parts-stack">
        {{-- Section 1: Create MAIRDOE Account --}}
        <section class="pl-permit-subpart" id="lto-item-mairdoe" aria-label="Create MAIRDOE Account">
            <div class="pl-permit-subpart-head">
                <h3 class="pl-permit-subpart-title">Create MAIRDOE Account</h3>
                <span class="ui-badge ui-badge-sm" :class="mairdoeComplete ? 'ui-badge-resolved' : 'ui-badge-cancelled'">
                    <span class="ui-badge-dot" aria-hidden="true"></span>
                    <span x-text="mairdoeComplete ? 'Saved' : 'Pending'">Pending</span>
                </span>
            </div>

            <form
                novalidate
                class="pl-permit-form"
                :class="{ 'is-readonly': !mairdoe.editing }"
                @submit.prevent="saveMairdoe($event)"
                @input="updateFormValidation($event.currentTarget)"
                @change="updateFormValidation($event.currentTarget)"
            >
                <div class="pl-permit-grid-2">
                    <x-ui.field label="MAIRDOE Account Number" for="lto-mairdoe-number" required>
                        <x-ui.input
                            id="lto-mairdoe-number"
                            name="mairdoe_account_number"
                            maxlength="120"
                            placeholder="Enter MAIRDOE account number"
                            x-model="mairdoe.accountNumber"
                            x-bind:disabled="!mairdoe.editing"
                            required
                        />
                    </x-ui.field>

                    <x-ui.field label="Date Created" for="lto-mairdoe-date">
                        <x-ui.input
                            id="lto-mairdoe-date"
                            type="date"
                            name="mairdoe_date_created"
                            x-model="mairdoe.dateCreated"
                            x-bind:disabled="!mairdoe.editing"
                        />
                    </x-ui.field>
                </div>

                <div x-show="mairdoe.editing || mairdoe.proofFile">
                    <x-ui.file-dropzone
                        replaceable
                        id="lto-mairdoe-proof"
                        name="mairdoe_proof_file"
                        title="Upload MAIRDOE Confirmation"
                        subtitle="Optional · PDF, JPG or PNG"
                        model="mairdoe.proofFile"
                        accept=".pdf,.jpg,.jpeg,.png"
                        formats="PDF, JPG or PNG"
                        :full="false"
                        on-preview="previewLocalFile('lto-mairdoe-proof', 'MAIRDOE Confirmation', mairdoe.proofFile)"
                        on-change="if ($event.target.files.length) { registerLocalFile('lto-mairdoe-proof', $event.target.files[0]); mairdoe.proofFile = $event.target.files[0].name; }"
                        on-remove="clearLocalPreview('lto-mairdoe-proof'); mairdoe.proofFile = ''; const el = document.getElementById('lto-mairdoe-proof'); if (el) el.value = '';"
                    />
                </div>

                <div class="pl-permit-actions-row">
                    <div class="pl-permit-actions-end">
                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            x-show="!mairdoe.editing"
                            x-cloak
                            @click="editMairdoe()"
                        >
                            <x-icons.pencil width="13" height="13" />
                            <span>Edit</span>
                        </x-ui.button>

                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            x-show="mairdoe.editing && mairdoe.saved"
                            x-cloak
                            @click="cancelMairdoe($el.closest('form'))"
                        >
                            Cancel
                        </x-ui.button>

                        <x-ui.button
                            type="submit"
                            variant="primary"
                            size="sm"
                            x-show="mairdoe.editing"
                        >
                            <span x-text="mairdoe.saved ? 'Save Changes' : 'Save'">Save</span>
                        </x-ui.button>
                    </div>
                </div>
            </form>
        </section>

        {{-- Section 2: Application Form --}}
        <section class="pl-permit-subpart" id="lto-item-application-form" aria-label="Application Form">
            <div class="pl-permit-subpart-head">
                <h3 class="pl-permit-subpart-title">Application Form</h3>
                <span class="ui-badge ui-badge-sm" :class="appFormComplete ? 'ui-badge-resolved' : (appFormDetailsComplete ? 'ui-badge-in-progress' : 'ui-badge-cancelled')">
                    <span class="ui-badge-dot" aria-hidden="true"></span>
                    <span x-text="appFormComplete ? 'Completed' : (appFormDetailsComplete ? 'Saved' : 'Pending')">Pending</span>
                </span>
            </div>

            <form
                novalidate
                class="pl-permit-form"
                :class="{ 'is-readonly': !appForm.editing }"
                @submit.prevent="saveAppForm($event)"
                @input="updateFormValidation($event.currentTarget)"
                @change="updateFormValidation($event.currentTarget)"
            >
                <div class="pl-permit-grid-2">
                    <x-ui.field label="Date" for="lto-form-date" required hint="Auto-assigned">
                        <x-ui.input
                            id="lto-form-date"
                            type="date"
                            name="application_date"
                            :value="$autoDate"
                            x-model="appForm.date"
                            readonly
                            x-bind:disabled="!appForm.editing"
                            required
                        />
                    </x-ui.field>

                    <x-ui.field label="Business Name" for="lto-form-business-name" required>
                        <x-ui.input
                            id="lto-form-business-name"
                            name="business_name"
                            maxlength="180"
                            placeholder="Business name"
                            x-model="appForm.businessName"
                            x-bind:disabled="!appForm.editing"
                            required
                        />
                    </x-ui.field>

                    <x-ui.field label="Business Address" for="lto-form-business-address" required full class="md:col-span-2">
                        <x-ui.textarea
                            id="lto-form-business-address"
                            name="business_address"
                            rows="2"
                            maxlength="500"
                            placeholder="Complete business address"
                            x-model="appForm.businessAddress"
                            x-bind:disabled="!appForm.editing"
                            required
                        ></x-ui.textarea>
                    </x-ui.field>

                    <x-ui.field label="Contact Number" for="lto-form-contact-number" required>
                        <x-ui.input
                            id="lto-form-contact-number"
                            type="tel"
                            name="contact_number"
                            maxlength="50"
                            placeholder="09XX XXX XXXX"
                            x-model="appForm.contactNumber"
                            x-bind:disabled="!appForm.editing"
                            required
                        />
                    </x-ui.field>

                    <x-ui.field label="Email Address" for="lto-form-email-address" required>
                        <x-ui.input
                            id="lto-form-email-address"
                            type="email"
                            name="email_address"
                            maxlength="160"
                            placeholder="name@company.com"
                            x-model="appForm.emailAddress"
                            x-bind:disabled="!appForm.editing"
                            required
                        />
                    </x-ui.field>

                    <x-ui.field label="Authorized Representative" for="lto-form-authorized-rep" required>
                        <x-ui.input
                            id="lto-form-authorized-rep"
                            name="authorized_representative"
                            maxlength="160"
                            placeholder="Full name"
                            x-model="appForm.authorizedRepresentative"
                            x-bind:disabled="!appForm.editing"
                            required
                        />
                    </x-ui.field>

                    <x-ui.field label="Designation" for="lto-form-designation" required>
                        <x-ui.input
                            id="lto-form-designation"
                            name="designation"
                            maxlength="120"
                            placeholder="Role or title"
                            x-model="appForm.designation"
                            x-bind:disabled="!appForm.editing"
                            required
                        />
                    </x-ui.field>
                </div>

                <div class="pt-1" x-show="appForm.editing || appForm.signedFormFile">
                    <x-ui.file-dropzone
                        replaceable
                        id="lto-application-form-file"
                        name="signed_application_form"
                        title="Upload Signed Application Form"
                        subtitle="Notarized copy · PDF, JPG or PNG"
                        model="appForm.signedFormFile"
                        accept=".pdf,.jpg,.jpeg,.png"
                        formats="PDF, JPG or PNG"
                        :full="false"
                        on-preview="previewLocalFile('lto-application-form-file', 'Signed Application Form', appForm.signedFormFile)"
                        on-change="if ($event.target.files.length) { registerLocalFile('lto-application-form-file', $event.target.files[0]); appForm.signedFormFile = $event.target.files[0].name; }"
                        on-remove="clearLocalPreview('lto-application-form-file'); appForm.signedFormFile = ''; const el = document.getElementById('lto-application-form-file'); if (el) el.value = '';"
                    />
                </div>

                <div class="pl-permit-actions-row">
                    <x-ui.button type="button" variant="secondary" size="sm" @click="exportFormPreview()">
                        <x-slot:icon><x-icons.printer width="14" height="14" /></x-slot:icon>
                        Print Form
                    </x-ui.button>

                    <div class="pl-permit-actions-end">
                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            x-show="!appForm.editing"
                            x-cloak
                            @click="editAppForm()"
                        >
                            <x-icons.pencil width="13" height="13" />
                            <span>Edit</span>
                        </x-ui.button>

                        <x-ui.button
                            type="button"
                            variant="secondary"
                            size="sm"
                            x-show="appForm.editing && appForm.saved"
                            x-cloak
                            @click="cancelAppForm($el.closest('form'))"
                        >
                            Cancel
                        </x-ui.button>

                        <x-ui.button
                            type="submit"
                            variant="primary"
                            size="sm"
                            x-show="appForm.editing"
                        >
                            <span x-text="appForm.saved ? 'Save Changes' : 'Save'">Save</span>
                        </x-ui.button>
                    </div>
                </div>
            </form>
        </section>
    </div>
</x-ui.panel>
