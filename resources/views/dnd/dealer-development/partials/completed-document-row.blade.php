@if ($embeddedForPermits)
@php
    $title = $row['title'];
@endphp

<div class="dd-doc-row {{ $row['can_access'] ? 'dd-row-clickable' : '' }}" role="listitem"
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
            @if (($embeddedForPermits && filled($row['date_label'])) || filled($row['signatory']))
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
                class="dd-doc-action-btn"
                @click.stop
            >
                <x-icons.download width="14" height="14" aria-hidden="true" />
                <span>Download</span>
            </a>
        @else
            <span class="dd-completed-action-muted">{{ $unavailableLabel }}</span>
        @endif
    </div>
</div>
@else
    @php
        [$title, $description, $formats] = match ($row['title']) {
            'Business Plan' => ['Business Plan', 'Final business plan', 'PDF, PowerPoint, XLSX or Word'],
            'Notice of Award' => ['Notice of Award', 'Issued by the distributor', 'PDF, PNG or JPEG'],
            'Secretary Certificate' => ['Secretary Certificate or Board Resolution', 'Signed and notarized', 'PDF, PNG or JPEG'],
            'Dealer Agreement' => ['Dealer Agreement', 'Executed agreement', 'PDF, PNG or JPEG'],
        };
        $primaryFile = $row['files'][0] ?? null;
        $canAccess = $row['can_access'];
        $previewAction = 'openFileGroup('.\Illuminate\Support\Js::from($title).', '.\Illuminate\Support\Js::from($row['files']).')';
        $uploadedAt = $primaryFile['uploaded_at'] ?? null;
        $documentDetail = match (true) {
            $canAccess && $uploadedAt !== null => 'Uploaded '.\Illuminate\Support\Carbon::parse($uploadedAt)->format('M j, Y'),
            $canAccess => 'File attached',
            $primaryFile !== null => 'File unavailable',
            default => $formats.' up to 10 MB',
        };
    @endphp

    <div class="dd-document-row" role="listitem">
        <div class="dd-document-heading">
            <h3 class="dd-part-title">{{ $title }}</h3>
            <p class="dd-document-detail">{{ $description }}@if (filled($row['signatory'])) &middot; {{ $row['signatory'] }}@endif</p>
        </div>
        <div @class(['dd-document-control', 'is-available' => $canAccess])>
            @if ($canAccess)
                <button type="button" class="dd-document-preview" aria-label="View {{ $title }}" @click="{{ $previewAction }}">
                    <x-icons.file-check class="dd-document-icon is-available" width="20" height="20" />
                    <span class="dd-document-control-copy">
                        <span class="dd-document-name" title="{{ $primaryFile['name'] }}">{{ $primaryFile['name'] }}</span>
                        <span class="dd-document-detail">{{ $documentDetail }}</span>
                    </span>
                </button>
                <div class="dd-document-actions">
                    <x-ui.button :href="$primaryFile['download_url']" variant="ghost" size="sm" class="dd-document-action"
                        aria-label="Download {{ $title }}" download="{{ $primaryFile['name'] }}">
                        <x-slot:icon><x-icons.download width="16" height="16" /></x-slot:icon>
                        Download
                    </x-ui.button>
                </div>
            @else
                <x-icons.file-text class="dd-document-icon" width="20" height="20" />
                <div class="dd-document-control-copy">
                    <span class="dd-document-name" @if ($primaryFile) title="{{ $primaryFile['name'] }}" @endif>{{ $primaryFile['name'] ?? 'No file uploaded' }}</span>
                    <span class="dd-document-detail">{{ $documentDetail }}</span>
                </div>
            @endif
        </div>
    </div>
@endif
