@props(['id', 'recipient', 'document', 'status', 'href'])

<x-ui.document-request-preview
    :id="$id"
    :label="'To '.$recipient"
    :href="$href"
    :documents="[[
        'label' => $document,
        'passes_gate' => $status === 'completed',
        'status' => $status === 'completed' ? 'valid' : 'missing',
    ]]"
    empty-message=""
/>
