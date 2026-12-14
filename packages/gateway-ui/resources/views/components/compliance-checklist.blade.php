@props([
    'id' => 'compliance-checklist',
    'title' => 'Compliance checklist',
    'completed',
    'total',
    'groups',
    'progressLabel' => 'prerequisites ready',
    'previewId' => 'uploadedFilePreviewDialog',
])

@php
    $total = max(0, (int) $total);
    $completed = max(0, min($total, (int) $completed));
    $percent = $total ? (int) round(100 * $completed / $total) : 0;
    $statuses = [
        'completed' => ['check', 'Completed'],
        'pending' => ['clock', 'Pending'],
        'locked' => ['lock-keyhole', 'Locked'],
        'optional' => ['circle-minus', 'Optional'],
        'not-started' => [null, 'Not Started'],
        'expired' => ['triangle-alert', 'Expired'],
    ];
@endphp

<aside id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes->class(['gateway-ui-checklist']) }}>
    <header class="gateway-ui-checklist-head">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <div class="gateway-ui-checklist-progress-label" id="{{ $id }}-progress">
            <span>{{ $completed }} of {{ $total }} {{ $progressLabel }}</span>
            <strong>{{ $percent }}%</strong>
        </div>
        <progress
            @class(['gateway-ui-checklist-progress', 'is-complete' => $total > 0 && $completed === $total])
            max="100"
            value="{{ $percent }}"
            aria-labelledby="{{ $id }}-progress"
        ></progress>
    </header>

    <ul class="gateway-ui-checklist-groups">
        @foreach ($groups as $group)
            @php
                $groupStatus = $group['status'] ?? 'not-started';
                [$groupIcon, $groupLabel] = $statuses[$groupStatus] ?? $statuses['not-started'];
            @endphp
            <li class="gateway-ui-checklist-group">
                <span class="gateway-ui-checklist-node is-{{ $groupStatus }}" title="{{ $groupLabel }}">
                    @if ($groupIcon)<x-gateway-ui::icon :name="$groupIcon" width="15" height="15" />@endif
                    <span class="gateway-ui-sr-only">{{ $groupLabel }}</span>
                </span>
                <section @class(['gateway-ui-checklist-card', 'is-selected' => $group['active'] ?? false])>
                    <div class="gateway-ui-checklist-row">
                        <h3>
                            @if (filled($group['href'] ?? null))
                                <a href="{{ $group['href'] }}">{{ $group['title'] }}</a>
                            @else
                                {{ $group['title'] }}
                            @endif
                        </h3>
                        <span class="gateway-ui-checklist-validity">Validity</span>
                    </div>
                    <ul class="gateway-ui-checklist-items">
                        @foreach ($group['items'] ?? [] as $item)
                            @php
                                $state = $item['status'] ?? 'not-started';
                                [$itemIcon, $itemStatus] = $statuses[$state] ?? [null, $state];
                                $validity = $item['validity'] ?? [];
                                $label = $item['label'];
                                $href = $item['href'] ?? null;
                                $preview = $item['previewUrl'] ?? null;
                                $itemTag = ($href || $preview) ? 'a' : 'span';
                            @endphp
                            <li class="gateway-ui-checklist-row">
                                <div class="gateway-ui-checklist-document is-{{ $state }}">
                                    @if ($itemIcon)<x-gateway-ui::icon :name="$itemIcon" width="13" height="13" />@endif
                                    <{{ $itemTag }}
                                        @if ($itemTag === 'a') href="{{ $href ?? $preview }}" @endif
                                        @if ($preview)
                                            data-gateway-ui-preview="{{ $previewId }}"
                                            data-preview-url="{{ $preview }}"
                                            data-preview-title="{{ $label }}"
                                            data-preview-name="{{ $item['filename'] ?? $label }}"
                                            data-preview-mime="{{ $item['mime'] ?? '' }}"
                                            data-download-url="{{ $item['downloadUrl'] ?? $href ?? $preview }}"
                                        @endif
                                    >{{ $label }}</{{ $itemTag }}>
                                    <span @class(['gateway-ui-checklist-status', 'gateway-ui-sr-only' => $state === 'completed'])>
                                        {{ $itemStatus }}
                                    </span>
                                </div>
                                @if (filled($validity['date'] ?? null))
                                    <time datetime="{{ $validity['date'] }}" class="gateway-ui-checklist-validity is-{{ $validity['state'] ?? 'valid' }}">
                                        {{ $validity['label'] ?? $validity['date'] }}
                                    </time>
                                @else
                                    <span class="gateway-ui-checklist-validity">{{ $validity['label'] ?? '—' }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            </li>
        @endforeach
    </ul>
</aside>
