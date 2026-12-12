@php
    $previousUploads = $versions
        ->filter(fn ($version) => ! $version->is_current && filled($version->file_path) && $version->file_path !== $permit?->file_path)
        ->unique('file_path');
@endphp

@if ($showEmpty || $previousUploads->isNotEmpty())
    <x-permits-licenses.document-history :title="$item['title']">
        <x-slot:count>{{ $previousUploads->count() }}</x-slot:count>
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
                                    'title' => $item['title'].' — '.$site->operating_name,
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
                        <time datetime="{{ $version->expiry_date->toDateString() }}">{{ $version->expiry_date->format('M j, Y') }}</time>
                    @else
                        —
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="3" class="text-[var(--ui-ink-muted)]">No previous uploads.</td>
            </tr>
        @endforelse
    </x-permits-licenses.document-history>
@endif
