@php
    $storagePanelTitle ??= 'DND storage';
    $storageTypes ??= \App\Models\DocumentStorageItem::TYPES;
    $storageStoreUrl ??= route('dnd.storage.store', \Illuminate\Support\Arr::only($location, ['company', 'dealerApplication', 'group']));
@endphp
@foreach ($storageTypes as $kind => [$label, $icon])
    @php
        $id = 'storage-'.$kind;
        $retry = old('kind') === $kind && $errors->any();
    @endphp
    <x-ui.dialog :id="$id" :title="$kind === 'folder' ? 'New folder' : $label" size="md" variant="info" :open="$retry"
        description="Saved in {{ $storagePanelTitle }} only. {{ $workflowScopeLabel ?? 'Dealer Development' }} stays unchanged.">
        <x-slot:icon><x-dynamic-component :component="'icons.'.$icon" width="19" height="19" /></x-slot:icon>
        <form id="{{ $id }}-form" action="{{ $storageStoreUrl }}"
            method="post" enctype="multipart/form-data" class="grid gap-3.5">
            @csrf
            <input type="hidden" name="kind" value="{{ $kind }}">
            @if ($year)<input type="hidden" name="year" value="{{ $year }}">@endif
            @if ($storage)<input type="hidden" name="storage" value="{{ $storage }}">@endif
            @if ($customFolder)<input type="hidden" name="custom_folder" value="{{ $customFolder->id }}">@endif
            @if ($kind === 'folder')
                <x-ui.field label="Folder name" :for="$id.'-name'" required>
                    <x-ui.input :id="$id.'-name'" name="title" :value="$retry && is_string(old('title')) ? old('title') : ''" maxlength="120" required autofocus />
                </x-ui.field>
            @else
                <div x-data="{ filename: '', isDirty: false }">
                    <x-ui.file-dropzone id="storage-attachment" name="attachment" model="filename" title="Upload file"
                        accept=".pdf,.jpg,.jpeg,.png" formats="PDF, PNG or JPEG up to 10 MB" :preview="false"
                        :small-icon-actions="true" :replaceable="true" :required="true" />
                </div>
            @endif
            @if ($retry)<x-ui.alert variant="danger">{{ $errors->first() }}</x-ui.alert>@endif
        </form>
        <x-slot:footer>
            <x-ui.button type="button" variant="secondary" @click="$el.closest('dialog').close()">Cancel</x-ui.button>
            <x-ui.button :form="$id.'-form'">{{ $kind === 'folder' ? 'Create folder' : 'Upload file' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
@endforeach
