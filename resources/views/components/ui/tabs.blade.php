@props([
    'id' => null,
    'label',
    'tabs' => [],
    'variant' => 'underline',
])

<div @if ($id) id="{{ $id }}" @endif {{ $attributes->class(['ui-tabs', 'ui-tabs-pill' => $variant === 'pill']) }} data-ui-tabs>
    <div class="ui-tablist" role="tablist" aria-label="{{ $label }}" data-ui-tablist>
        @foreach ($tabs as $tab)
            @php
                $isSelected = (bool) ($tab['selected'] ?? false);
                $isDisabled = (bool) ($tab['disabled'] ?? false);
                $tabId = $tab['id'];
                $panelId = $tab['panelId'] ?? null;
            @endphp
            <button
                type="button"
                id="{{ $tabId }}"
                role="tab"
                class="ui-tab"
                aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                tabindex="{{ $isSelected ? '0' : '-1' }}"
                @if ($panelId) data-ui-tab-panel="{{ $panelId }}" @endif
                @if ($isDisabled) disabled @endif
            >
                <span class="ui-tab-label">{{ $tab['label'] }}</span>
                @if (isset($tab['badge']) && $tab['badge'] !== '' && $tab['badge'] !== null)
                    <span class="ui-tab-badge">{{ $tab['badge'] }}</span>
                @endif
            </button>
        @endforeach

        @isset($tablist)
            {{ $tablist }}
        @endisset
    </div>

    @if (trim((string) $slot) !== '')
        <div class="ui-tab-panels">
            {{ $slot }}
        </div>
    @endif
</div>
