@php
    $maxArchiveYear = now(config('compliance.sla.timezone', 'Asia/Manila'))->year - 1;
    $minArchiveYear = 2004;
    $selectedArchiveYear = old('document_year', $archiveDefaultYear);
@endphp

<x-ui.dialog id="directory-archive-dialog" title="Archive past document" size="md">
    <form id="directory-archive-form" method="post" action="{{ $archiveStoreUrl }}" enctype="multipart/form-data" class="grid gap-4"
        x-data="{
            selectedYear: @js((string) $selectedArchiveYear),
            validityDate: @js(old('validity_date', $selectedArchiveYear ? $selectedArchiveYear.'-12-31' : '')),
        }">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Document Type" for="archive-document-type" required>
                <x-ui.select id="archive-document-type" name="document_type" required>
                    <option value="">Select document type</option>
                    @foreach ($archiveDocumentTypes as $typeKey => $meta)
                        <option value="{{ $typeKey }}" @selected(old('document_type') === $typeKey)>{{ $meta['label'] }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>

            <x-ui.field label="Document Year" for="archive-document-year" required hint="Must be between {{ $minArchiveYear }} and {{ $maxArchiveYear }}.">
                <x-ui.select id="archive-document-year" name="document_year" required
                    x-model="selectedYear"
                    @change="validityDate = selectedYear ? `${selectedYear}-12-31` : ''">
                    <option value="">Select year</option>
                    @if ($maxArchiveYear >= $minArchiveYear)
                        @foreach (range($maxArchiveYear, $minArchiveYear) as $archiveYear)
                            <option value="{{ $archiveYear }}" @selected((string) $selectedArchiveYear === (string) $archiveYear)>{{ $archiveYear }}</option>
                        @endforeach
                    @endif
                </x-ui.select>
            </x-ui.field>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Validity Date" for="archive-validity-date" required>
                <x-ui.input id="archive-validity-date" type="date" name="validity_date" :value="old('validity_date', $selectedArchiveYear ? $selectedArchiveYear.'-12-31' : '')" x-model="validityDate" required />
            </x-ui.field>

            <x-ui.field label="Permit/Document Number" for="archive-reference-number" required>
                <x-ui.input id="archive-reference-number" type="text" name="reference_number" maxlength="120"
                    :value="old('reference_number')" placeholder="Enter permit or document #" required />
            </x-ui.field>
        </div>

        <div x-data="{ archiveFile: '', isDirty: false }">
            <x-ui.field label="Archive File" for="archive-document-file" required>
                <x-ui.file-dropzone id="archive-document-file" name="attachment" model="archiveFile" title="Choose archived file"
                    on-change="archiveFile = $event.target.files[0]?.name || ''"
                    accept=".pdf,.jpg,.jpeg,.png" formats="PDF, PNG or JPEG up to 10 MB" :preview="false" :required="true" />
            </x-ui.field>
        </div>
    </form>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" @click="$el.closest('dialog').close()">Cancel</x-ui.button>
        <x-ui.button form="directory-archive-form" variant="primary">Save Archive</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
