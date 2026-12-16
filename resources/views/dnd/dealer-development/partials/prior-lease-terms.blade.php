@if ($priorLeaseTerms !== [])
    <div class="dd-completed-subgroup">
        <h3 class="dd-completed-subgroup-title">Prior Signed Lease Terms</h3>
        @foreach ($priorLeaseTerms as $term)
            <section class="dd-part-box">
                <h4 class="dd-part-title">{{ $term['start_date'] ?: 'Start date unavailable' }} to {{ $term['end_date'] }}</h4>
                <dl class="dd-lease-terms-dl mt-2">
                    @if (filled($term['monthly_rent']))
                        <div class="dd-lease-terms-dl-row">
                            <dt>Starting Monthly Rent</dt><dd>₱{{ number_format((float) $term['monthly_rent'], 2) }}</dd>
                        </div>
                    @endif
                    @if (filled($term['annual_escalation']))
                        <div class="dd-lease-terms-dl-row">
                            <dt>Annual Escalation</dt><dd>{{ $term['annual_escalation'] }}%</dd>
                        </div>
                    @endif
                    @if ($term['escalation_start_date'])
                        <div class="dd-lease-terms-dl-row">
                            <dt>Escalation Start Date</dt><dd>{{ $term['escalation_start_date'] }}</dd>
                        </div>
                    @endif
                </dl>
                @if ($term['documents'] !== [])
                    <ul class="flex flex-wrap items-center gap-2 mt-2">
                        @foreach ($term['documents'] as $document)
                            <li class="flex items-center gap-1.5">
                                @if ($document['download_url'])
                                    <span>{{ $document['label'] }}</span>
                                    <a class="dd-view-pdf-btn" href="{{ $document['download_url'] }}" aria-label="Download {{ $document['label'] }}" title="Download">
                                        <x-icons.download width="13" height="13" aria-hidden="true" />
                                    </a>
                                @else
                                    <span>{{ $document['label'] }} unavailable</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
@endif
