@php
    $title = ! $embeddedForPermits && $row['title'] === 'Secretary Certificate'
        ? 'Secretary Certificate or Board Resolution'
        : $row['title'];
@endphp

<div @class(['dd-doc-row', 'dd-document-entry' => ! $embeddedForPermits, 'dd-row-clickable' => $row['can_access']]) role="listitem"
    @if ($row['can_access']) @click='openFileGroup(@json($title), @json($row["files"]))' @endif>
    <div class="dd-doc-row-main">
        <span class="dd-doc-icon {{ $row['can_access'] ? 'is-ready' : '' }}" aria-hidden="true">
            <x-icons.file-text width="18" height="18" />
        </span>
        <div class="dd-doc-info">
            <div class="dd-doc-title-line">
                @if ($embeddedForPermits && filled($row['part']))
                    <span class="dd-doc-part-tag">{{ $row['part'] }}</span>
                @endif
                <span class="dd-doc-title">{{ $title }}</span>
                @if ($embeddedForPermits)
                    <span class="dd-doc-status-pill {{ $row['is_complete'] ? 'is-complete' : 'is-pending' }}">
                        @if ($row['is_complete'])
                            <x-icons.circle-check width="12" height="12" aria-hidden="true" />
                        @endif
                        <span>{{ $row['status_label'] }}</span>
                    </span>
                @endif
            </div>
            @if (($embeddedForPermits && filled($row['date_label'])) || filled($row['signatory']) || filled($row['validity'] ?? '') || filled($row['document_number'] ?? ''))
                <div class="dd-doc-meta-line">
                    @if ($embeddedForPermits && filled($row['date_label']))
                        <span class="dd-doc-meta-item dd-completed-tabular">
                            <x-icons.calendar width="13" height="13" aria-hidden="true" />
                            <span>{{ $row['date_label'] }}</span>
                        </span>
                    @endif
                    @if (! empty($row['signatory']))
                        <span class="dd-doc-meta-item">
                            <x-icons.user-round width="13" height="13" aria-hidden="true" />
                            <span>{{ $row['signatory'] }}</span>
                        </span>
                    @endif
                    @if (filled($row['validity'] ?? ''))
                        <span class="dd-doc-meta-item dd-completed-tabular">Valid until {{ $row['validity'] }}</span>
                    @endif
                    @if (filled($row['document_number'] ?? ''))
                        <span class="dd-doc-meta-item">Document Number {{ $row['document_number'] }}</span>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="dd-doc-row-actions">
        @if ($row['can_access'])
            @php $primaryFile = $row['files'][0]; @endphp
            <button
                type="button"
                class="dd-doc-action-btn dd-doc-action-view"
                @click.stop='openFileGroup(@json($title), @json($row["files"]))'
            >
                <x-icons.eye width="14" height="14" aria-hidden="true" />
                <span>View</span>
            </button>
            <a
                href="{{ $primaryFile['download_url'] }}"
                download="{{ $primaryFile['name'] }}"
                aria-label="Download {{ $title }}" title="Download"
                class="dd-doc-action-btn"
                @click.stop
            >
                <x-icons.download width="14" height="14" aria-hidden="true" />
            </a>
        @else
            <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
        @endif
    </div>
</div>
