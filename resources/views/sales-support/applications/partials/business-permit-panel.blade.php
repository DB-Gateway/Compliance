<div class="grid gap-4">
    <x-ui.table :caption="$documentTableCaption ?? 'Business Permit'" class="dd-corporate-docs-table">
        <x-slot:head>
            <tr>
                <th scope="col">Documents</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
            </tr>
        </x-slot:head>
        @foreach ($businessPermitDocuments as $doc)
            @php
                $expired = $doc['expired'] ?? false;
                $completed = $doc['available'] && ! $expired;
                $previewPayload = $doc['available']
                    ? ['title' => $doc['title'], 'file_name' => $doc['file_name'], 'preview_url' => $doc['preview_url'], 'download_url' => $doc['download_url']]
                    : null;
            @endphp
            <tr data-business-permit-doc="{{ $doc['key'] }}"
                @class(['cursor-pointer' => $doc['available']])
                @if ($previewPayload) x-on:click='$dispatch("company-document-preview", @json($previewPayload))' @endif>
                <td data-label="Documents">
                    <div class="dd-corporate-doc-cell">
                        <span class="dd-repo-check {{ $completed ? '' : 'is-pending' }}" aria-hidden="true">
                            @if ($completed)
                                <x-icons.circle-check width="15" height="15" />
                            @else
                                <x-icons.clock width="15" height="15" />
                            @endif
                        </span>
                        @if ($previewPayload)
                            <button type="button"
                                class="dd-corporate-doc-title text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
                                x-on:click.stop='$dispatch("company-document-preview", @json($previewPayload))'
                                aria-label="Preview {{ $doc['title'] }}">
                                {{ $doc['title'] }}
                            </button>
                        @else
                            <span class="dd-corporate-doc-title">{{ $doc['title'] }}</span>
                        @endif
                    </div>
                </td>
                <td data-label="Status">
                    <span class="ui-badge ui-badge-sm {{ $completed ? 'ui-badge-resolved' : 'ui-badge-pending' }}">
                        {{ $completed ? 'Completed' : ($expired && $doc['available'] ? 'Expired' : ($doc['pending_label'] ?? 'Pending')) }}
                    </span>
                </td>
                <td data-label="Actions">
                    <div class="dd-corporate-doc-actions">
                        @if ($doc['available'])
                            <a class="dd-view-pdf-btn" href="{{ $doc['download_url'] }}" x-on:click.stop aria-label="Download {{ $doc['title'] }}">
                                <x-icons.download width="13" height="13" class="text-[var(--ui-crimson-600)]" aria-hidden="true" />
                                <span>{{ str_ends_with(strtolower((string) $doc['file_name']), '.pdf') ? 'PDF' : 'Download' }}</span>
                            </a>
                        @else
                            <span class="text-[var(--ui-ink-subtle)]">—</span>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.table>
</div>
