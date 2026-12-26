@php
    $permitType = $permitType ?? ($item['key'] ?? '');
    $title = $title ?? ($item['title'] ?? 'Permit');
    $expiringTypes = array_merge(
        \App\Models\SitePermit::EXPIRING_TYPES_REQUIRING_DATE,
        [\App\Models\SitePermit::TYPE_BUILDING_INSPECTION, 'business_permit']
    );
    $isExpiringType = in_array($permitType, $expiringTypes, true);
    $previousUploads = $versions
        ->filter(fn ($version) => ! $version->is_current && filled($version->file_path) && $version->file_path !== $permit?->file_path)
        ->unique('file_path');
    $archivedUploads = ($archivedPermitHistory ?? collect())->get($permitType, collect());
    $totalCount = $previousUploads->count() + $archivedUploads->count();
@endphp

@if ($isExpiringType && ($showEmpty || $totalCount > 0))
    <x-permits-licenses.document-history :title="$title">
        <x-slot:count>{{ $totalCount }}</x-slot:count>
        @if ($totalCount > 0 && ! ($dealerClosed ?? false))
            <x-slot:actions>
                <button type="button" class="ui-btn ui-btn-ghost ui-btn-xs pl-permit-history-add-btn"
                    @click.stop.prevent="$dispatch('open-past-record-dialog', { type: @js($permitType), title: @js($title) })">
                    + Add past record
                </button>
            </x-slot:actions>
        @endif
        @foreach ($archivedUploads as $archive)
            @php
                $archiveFileName = $archive->original_file_name ?: 'Archived file';
                $archiveAvailable = filled($archive->file_path) && \Illuminate\Support\Facades\Storage::disk('local')->fileExists($archive->file_path);
                $archivePreviewUrl = $archiveAvailable ? route('permits-licenses.documents.archives.file', [$archive, 'preview' => 1]) : null;
            @endphp
            <tr>
                <td>
                    <span class="pl-permit-history-file">
                        <x-icons.file-text width="16" height="16" />
                        @if ($archiveAvailable)
                            <a href="{{ $archivePreviewUrl }}" class="min-w-0 text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
                                aria-label="Preview {{ $archiveFileName }}"
                                @click.prevent="$dispatch('company-document-preview', @js([
                                    'title' => $title.' ('.$archive->document_year.') — '.$site->operating_name,
                                    'file_name' => $archiveFileName,
                                    'reference_number' => $archive->reference_number,
                                    'preview_url' => $archivePreviewUrl,
                                    'download_url' => route('permits-licenses.documents.archives.file', [$archive, 'download' => 1]),
                                ]))">{{ $archiveFileName }}</a>
                        @else
                            <span>{{ $archiveFileName }} <span class="text-[var(--ui-ink-muted)]">(file unavailable)</span></span>
                        @endif
                    </span>
                </td>
                <td>
                    <div class="flex items-center gap-1.5">
                        <x-ui.badge variant="neutral" size="sm">Archived {{ $archive->document_year }}</x-ui.badge>
                    </div>
                </td>
                <td>
                    @if ($archive->validity_date)
                        @php
                            $archiveExpired = $archive->isExpired();
                        @endphp
                        <time datetime="{{ $archive->validity_date->toDateString() }}" @class(['font-medium text-[var(--ui-status-danger)]' => $archiveExpired])>{{ $archive->validity_date->format('M j, Y') }}</time>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @endforeach
        @forelse ($previousUploads as $version)
            @php
                $expired = $version->isExpired();
                $fileName = $version->original_file_name ?: 'Unnamed file';
                $fileAvailable = \App\Services\PermitsLicenses\PermitComplianceStorage::hasFile($version->file_path);
                $previewUrl = $fileAvailable ? route('permits-licenses.sites.permits.download', [$site, $version, 'preview' => 1]) : null;
            @endphp
            <tr>
                <td>
                    <span class="pl-permit-history-file">
                        <x-icons.file-text width="16" height="16" />
                        @if ($fileAvailable)
                            <a href="{{ $previewUrl }}" class="min-w-0 text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
                                aria-label="Preview {{ $fileName }}"
                                @click.prevent="$dispatch('company-document-preview', @js([
                                    'title' => $title.' — '.$site->operating_name,
                                    'file_name' => $fileName,
                                    'preview_url' => $previewUrl,
                                    'download_url' => route('permits-licenses.sites.permits.download', [$site, $version]),
                                ]))">{{ $fileName }}</a>
                        @else
                            <span>{{ $fileName }} <span class="text-[var(--ui-ink-muted)]">(file unavailable)</span></span>
                        @endif
                    </span>
                </td>
                <td><x-ui.badge :variant="$expired ? 'danger' : 'neutral'" size="sm">{{ $expired ? 'Expired' : 'Superseded' }}</x-ui.badge></td>
                <td>
                    @if ($version->expiry_date)
                        <time datetime="{{ $version->expiry_date->toDateString() }}" @class(['font-medium text-[var(--ui-status-danger)]' => $expired])>{{ $version->expiry_date->format('M j, Y') }}</time>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            @if ($archivedUploads->isEmpty())
                <tr>
                    <td colspan="3">
                        <div class="pl-permit-history-empty-row">
                            <span class="text-[var(--ui-ink-muted)]">No previous uploads.</span>
                            @unless ($dealerClosed ?? false)
                                <button type="button" class="ui-btn ui-btn-ghost ui-btn-xs pl-permit-history-add-btn"
                                    @click.stop.prevent="$dispatch('open-past-record-dialog', { type: @js($permitType), title: @js($title) })">
                                    + Add past record
                                </button>
                            @endunless
                        </div>
                    </td>
                </tr>
            @endif
        @endforelse
    </x-permits-licenses.document-history>
@endif
