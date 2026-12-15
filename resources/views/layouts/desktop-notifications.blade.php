<section class="gw-desktop-alerts" id="gw-desktop-alerts" aria-label="Desktop notifications"
    data-desktop-notifications
    data-choice="{{ is_null($user->desktop_notifications) ? '' : ($user->desktop_notifications ? 'enabled' : 'disabled') }}"
    data-account="{{ $user->getKey() }}"
    data-public-key="{{ config('browser-push.publicKey') }}"
    data-worker="{{ asset('notification-worker.js') }}"
    data-settings-url="{{ route('notifications.desktop') }}"
    data-connected="{{ session()->has(\App\Http\Controllers\BrowserPushController::SESSION_DEVICE) ? 'true' : 'false' }}"
    @unless ($isNotificationSettings) hidden @endunless>
    <span class="gw-notification-item-icon" aria-hidden="true"><x-icons.bell width="17" height="17" /></span>
    <div class="gw-desktop-alerts-copy">
        <strong>Desktop notifications</strong>
        <p data-desktop-status role="status">Get a desktop alert for new Gateway notifications, even when the site is closed.</p>
    </div>
    <div class="gw-desktop-alerts-actions">
        <x-ui.button type="button" size="sm" variant="secondary" data-desktop-disable>Keep in-app only</x-ui.button>
        <x-ui.button type="button" size="sm" data-desktop-enable>Enable desktop alerts</x-ui.button>
    </div>
</section>
