@if ($dispatchHistory !== [])
    <div class="dd-completed-subgroup">
        <h3 class="dd-completed-subgroup-title">Dispatched Document Versions</h3>
        @foreach ($dispatchHistory as $dispatch)
            <section class="dd-part-box">
                <h4 class="dd-part-title">{{ $dispatch['company_name'] }} · {{ $dispatch['dispatched_date'] }}</h4>
                <ul class="grid gap-2 mt-2">
                    @foreach ($dispatch['documents'] as $document)
                        <li class="flex items-center gap-3">
                            <span>{{ $document['title'] }} · v{{ $document['version_number'] }}</span>
                            @if ($document['download_url'])
                                <a class="dd-view-pdf-btn" href="{{ $document['download_url'] }}">
                                    <x-icons.download width="13" height="13" aria-hidden="true" />
                                    Download<span class="sr-only"> {{ $document['title'] }} version {{ $document['version_number'] }}</span>
                                </a>
                            @else
                                <span>File unavailable</span>
                            @endif
                        </li>
                    @endforeach
                    @if (isset($dispatch['authorization_file_id']))
                        <li class="flex items-center gap-3">
                            <span>Secretary’s Certificate or Board Resolution</span>
                            @if ($dispatch['authorization_download_url'])
                                <a class="dd-view-pdf-btn" href="{{ $dispatch['authorization_download_url'] }}">
                                    <x-icons.download width="13" height="13" aria-hidden="true" />
                                    Download<span class="sr-only"> dispatched authorization</span>
                                </a>
                            @else
                                <span>File unavailable</span>
                            @endif
                        </li>
                    @endif
                </ul>
            </section>
        @endforeach
    </div>
@endif

@if ($dispatchWithoutVersions)
    <p class="text-sm">No document versions were recorded for this dispatch.</p>
@endif
