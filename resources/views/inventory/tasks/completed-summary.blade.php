@php
    $documentTitle = 'Signed Unsold-Unit Document';
    $fileName = $task->signed_name ?: 'Signed Unsold Units.pdf';
    $downloadUrl = route('inventory.tasks.file', $accreditation);
    $preview = [
        'title' => $documentTitle,
        'file_name' => $fileName,
        'preview_url' => route('inventory.tasks.file', ['accreditation' => $accreditation, 'preview' => 1]),
        'download_url' => $downloadUrl,
    ];
@endphp

<x-ui.panel variant="dossier" title="Document Summary" title-id="inventory-summary-title" aria-labelledby="inventory-summary-title">
    <x-slot:icon><x-icons.file-text width="20" height="20" /></x-slot:icon>

    <div class="dd-completed-section-stack">
        <dl class="dd-completed-dl dd-completed-dl-3">
            <div class="dd-completed-dl-item">
                <dt>Total Unsold Units</dt>
                <dd>{{ count($task->units ?? []) }}</dd>
            </div>
            <div class="dd-completed-dl-item">
                <dt>Submitter</dt>
                <dd>{{ filled($task->submitter_name) ? $task->submitter_name : 'Not recorded' }}</dd>
            </div>
            <div class="dd-completed-dl-item">
                <dt>Designation</dt>
                <dd>{{ filled($task->designation) ? $task->designation : 'Not recorded' }}</dd>
            </div>
        </dl>

        <div class="dd-doc-list dd-doc-list-compact">
            <div class="dd-doc-row">
                <div class="dd-doc-row-main">
                    <span @class(['dd-doc-icon', 'is-ready' => $hasSignedFile]) aria-hidden="true">
                        <x-icons.file-text width="18" height="18" />
                    </span>
                    <div class="dd-doc-info">
                        <div class="dd-doc-title-line">
                            <span class="dd-doc-title">{{ $documentTitle }}</span>
                        </div>
                        @if ($hasSignedFile)
                            <span class="dd-file-card-name" title="{{ $fileName }}">{{ $fileName }}</span>
                        @else
                            <span class="dd-completed-action-muted">Signed PDF unavailable</span>
                        @endif
                    </div>
                </div>
                @if ($hasSignedFile)
                    <div class="dd-doc-row-actions" x-data>
                        <button type="button" class="dd-doc-action-btn dd-doc-action-view"
                            aria-label="View signed PDF" aria-haspopup="dialog" aria-controls="viewCurrentFileDialog"
                            @click="$dispatch('company-document-preview', @js($preview))">
                            <x-icons.eye width="14" height="14" aria-hidden="true" />
                            <span>View</span>
                        </button>
                        <a href="{{ $downloadUrl }}" class="dd-doc-action-btn" aria-label="Download signed PDF">
                            <x-icons.download width="14" height="14" aria-hidden="true" />
                            <span>Download</span>
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-ui.panel>
