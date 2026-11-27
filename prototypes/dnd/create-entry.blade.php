<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Create New Entry · Gateway DND Preview</title>
    <style>{!! $gatewayCss !!}</style>
    <style>
        [x-cloak]{display:none!important}
        .preview-content{max-width:1100px;margin-inline:auto}
        .preview-actions{display:flex;gap:12px;flex-wrap:wrap;justify-content:flex-end;margin-top:24px;border-top:1px solid var(--ui-divider);padding-top:18px}
        .company-row{display:flex;align-items:center;gap:8px}.company-row input{min-width:0;flex:1}.company-row button{flex:none}
        .preview-address{margin-top:14px}.preview-address dd{margin:4px 0;color:var(--ui-ink)}
        dialog{width:min(480px,calc(100% - 32px));margin:auto;border:1px solid var(--ui-border);border-radius:12px;padding:24px;color:var(--ui-ink);box-shadow:var(--ui-shadow-lg)}
        dialog::backdrop{background:rgba(3,17,30,.55)}dialog .ui-field{margin-top:14px}
        .preview-message{margin-top:16px;color:var(--ui-status-done)}
        @media(max-width:1050px){.preview-content .dd-form-grid{grid-template-columns:1fr}}
        @media(max-width:640px){.gateway-sidebar{display:none}.gateway-page{padding:16px}.dd-form-grid{grid-template-columns:1fr}.gateway-topbar{padding-inline:16px}}
    </style>
    <script>
        function entryPreview() {
            return {
                companies: [
                    { name: 'Alder Coast Motors, Inc.', address: '12 Sample Avenue, Cebu City' },
                    { name: 'Juniper Automotive Corp.', address: '84 Example Street, Makati City' }
                ],
                dealer: '', company: '', legalName: '', address: '', saved: false, message: '',
                get selected() { return this.companies.find(c => c.name === this.company.trim()) },
                edit() { this.saved = false; this.message = ''; this.$refs.company.setCustomValidity('') },
                openCompany() {
                    this.legalName = this.selected ? '' : this.company.trim();
                    this.address = '';
                    this.$refs.legal.setCustomValidity('');
                    this.$refs.dialog.showModal();
                    this.$refs.legal.focus();
                },
                addCompany() {
                    const name = this.legalName.trim(), address = this.address.trim();
                    if (!name || !address) {
                        const field = !name ? this.$refs.legal : this.$refs.address;
                        field.setCustomValidity('Enter a value.'); field.reportValidity(); return;
                    }
                    const existing = this.companies.find(c => c.name.toLowerCase() === name.toLowerCase());
                    if (existing) {
                        this.$refs.legal.setCustomValidity('This sample company already exists. Select it from the list.');
                        this.$refs.legal.reportValidity(); return;
                    }
                    this.companies.push({ name, address }); this.company = name; this.edit();
                    this.$refs.dialog.close(); this.$refs.company.focus();
                },
                save() {
                    if (!this.dealer.trim()) {
                        this.$refs.dealer.setCustomValidity('Enter the dealership operating name.');
                        this.$refs.dealer.reportValidity(); return;
                    }
                    if (!this.selected) {
                        this.$refs.company.setCustomValidity('Select a listed company or use Add company.');
                        this.$refs.company.reportValidity(); return;
                    }
                    this.saved = true; this.message = 'Site saved in this preview: ' + this.dealer.trim() + ' · ' + this.selected.name;
                }
            };
        }
    </script>
</head>
<body x-data="entryPreview()">
<div class="gateway-shell">
    <aside class="gateway-sidebar" aria-label="Gateway workspace">
        <div class="gateway-brand-panel">
            <div class="gateway-brand-mark"><img class="gateway-logo-emblem-image" src="{{ $emblem }}" alt=""></div>
            <img class="gateway-brand-name" src="{{ $wordmark }}" alt="Gateway">
            <p class="gateway-brand-system">COMPLIANCE<br>MANAGEMENT SYSTEM</p>
        </div>
        <div class="gateway-menu">
            <span class="gateway-menu-label">DND</span>
            <div class="gateway-menu-link is-active"><span class="gateway-menu-icon"><x-icons.building-2 /></span>Dealer Development</div>
        </div>
    </aside>
    <main class="gateway-main">
        
        <div class="gateway-page"><div class="dd-entry-page preview-content">
            <header class="dd-page-header">
                <div><p class="dd-breadcrumb">DND <x-icons.chevron-right width="13"/> Dealer Development</p>
                <h1 class="ui-page-header-title">Create New Entry</h1>
                <p class="ui-page-header-subtitle">Start a site with its operating name and applicant legal company.</p></div>
                <x-ui.badge variant="neutral">Local preview</x-ui.badge>
            </header>
            <form @submit.prevent="save">
                <x-ui.panel title="Dealer Information" subtitle="Identify the dealership and the company applying for this site.">
                    <x-slot:icon><x-icons.building-2 /></x-slot:icon>
                    <div class="dd-form-grid">
                        <x-ui.field for="dealer" label="Dealership operating name" :required="true">
                            <x-ui.input id="dealer" x-ref="dealer" x-model="dealer" @input="$el.setCustomValidity(''); edit()" placeholder="e.g., Alder Coast Cebu" required />
                        </x-ui.field>
                        <x-ui.field for="company" label="Applicant legal company" :required="true">
                            <div class="company-row">
                                <x-ui.input id="company" x-ref="company" list="companies" x-model="company" @input="edit()" placeholder="Search or select a company" required />
                                <x-ui.button type="button" variant="secondary" @click="openCompany()"><x-slot:icon><x-icons.plus /></x-slot:icon> Add company</x-ui.button>
                            </div>
                            <datalist id="companies"><template x-for="item in companies" :key="item.name"><option :value="item.name"></option></template></datalist>
                        </x-ui.field>
                    </div>
                    <dl x-show="selected" x-cloak class="preview-address"><dt class="ui-field-label">Company legal address</dt><dd x-text="selected?.address"></dd></dl>
                    <div class="preview-actions"><x-ui.button type="submit" x-bind:disabled="saved"><x-slot:icon><x-icons.save /></x-slot:icon> Save site</x-ui.button></div>
                    <p role="status" class="preview-message" x-text="message" x-show="message" x-cloak></p>
                </x-ui.panel>
            </form>
            <dialog x-ref="dialog" aria-labelledby="company-heading">
                <form @submit.prevent="addCompany">
                    <h2 id="company-heading" class="ui-panel-title">Add applicant company</h2>
                    <x-ui.field label="Legal company name" for="legal" :required="true"><x-ui.input id="legal" x-ref="legal" x-model="legalName" @input="$el.setCustomValidity('')" required /></x-ui.field>
                    <x-ui.field label="Company legal address" for="address" :required="true"><x-ui.input id="address" x-ref="address" x-model="address" @input="$el.setCustomValidity('')" required /></x-ui.field>
                    <div class="preview-actions">
                        <x-ui.button type="button" variant="secondary" @click="$refs.dialog.close()">Cancel</x-ui.button>
                        <x-ui.button type="submit">Add and select</x-ui.button>
                    </div>
                </form>
            </dialog>
        </div></div>
    </main>
</div>
<script>{!! $alpineJs !!}</script>
</body>
</html>
