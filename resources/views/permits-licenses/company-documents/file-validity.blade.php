<span
    class="ui-badge ui-badge-sm pl-proto-num whitespace-nowrap"
    :class="{
        'ui-badge-denied': file.validity.code === 'expired',
        'ui-badge-in-progress': file.validity.code === 'expiring_soon',
        'ui-badge-resolved': file.validity.code === 'valid',
        'ui-badge-cancelled': file.validity.code === 'no_expiry' || file.validity.code === 'not_recorded',
    }"
>
    <span class="ui-badge-dot" aria-hidden="true"></span>
    <span x-text="file.validity.badgeLabel"></span>
</span>
