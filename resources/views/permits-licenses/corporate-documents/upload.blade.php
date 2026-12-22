    <x-ui.dialog id="uploadCorporateDocDialog" title="Upload Corporate Document Version" size="md" :open="$uploadErrors->any()">
        <form method="POST" action="{{ $uploadAction }}" enctype="multipart/form-data" data-document-upload class="grid gap-4">
            @csrf
            @if ($uploadErrors->any())
                <x-ui.alert variant="error" title="Please fix the following" :messages="$uploadErrors->all()" />
            @endif

            @isset($fixedCompany)
                <p>{{ $fixedCompany->legal_name }}</p>
            @else
            <x-ui.field label="Legal Company" for="corp_company_id" error-bag="uploadCorporateDocument" required>
                <x-ui.select id="corp_company_id" name="company_id" error-bag="uploadCorporateDocument" required>
                    <option value="">Select company</option>
                    @foreach ($allCompanies as $c)
                        <option value="{{ $c->id }}" @selected((string) old('company_id') === (string) $c->id)>{{ $c->legal_name }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            @endisset
            <x-ui.field label="Document Type" for="corp_document_type" error-bag="uploadCorporateDocument" required>
                <x-ui.select id="corp_document_type" name="document_type" error-bag="uploadCorporateDocument" required>
                    @foreach (\App\Models\CorporateDocument::uploadTypesFor(auth()->user()) as $key => $label)
                        <option value="{{ $key }}" @selected(old('document_type') === $key)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Version Label" for="corp_document_label" error-bag="uploadCorporateDocument">
                <x-ui.input id="corp_document_label" name="document_label" :value="old('document_label')" error-bag="uploadCorporateDocument" maxlength="200" placeholder="e.g. 2026 General Information Sheet (SEC Received)" />
            </x-ui.field>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Document / Registration Number" for="corp_document_number" error-bag="uploadCorporateDocument">
                    <x-ui.input id="corp_document_number" name="document_number" :value="old('document_number')" error-bag="uploadCorporateDocument" maxlength="120" />
                </x-ui.field>

                <x-ui.field label="Filing / Issue Date" for="corp_filing_date" error-bag="uploadCorporateDocument">
                    <x-ui.input id="corp_filing_date" type="date" name="filing_date" :value="old('filing_date')" error-bag="uploadCorporateDocument" />
                </x-ui.field>
            </div>

            <x-ui.field label="Document File (PDF, JPG, PNG — max 10 MB)" for="corp_document_file" error-bag="uploadCorporateDocument" required>
                <x-ui.file-input id="corp_document_file" name="document_file" error-bag="uploadCorporateDocument" accept=".pdf,.jpg,.jpeg,.png" required />
            </x-ui.field>

            <x-ui.field label="Notes" for="corp_notes" error-bag="uploadCorporateDocument">
                <x-ui.textarea id="corp_notes" name="notes" :value="old('notes')" error-bag="uploadCorporateDocument" />
            </x-ui.field>

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
                <x-ui.button type="submit">Upload New Version</x-ui.button>
            </div>
        </form>
    </x-ui.dialog>
