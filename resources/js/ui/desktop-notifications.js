const panel = document.querySelector('[data-desktop-notifications]');

if (panel) {
    const status = panel.querySelector('[data-desktop-status]');
    const enable = panel.querySelector('[data-desktop-enable]');
    const disable = panel.querySelector('[data-desktop-disable]');
    const isSettings = !panel.hidden;
    const storageKey = `gateway-desktop-alerts-${panel.dataset.account}`;
    const supported = window.isSecureContext && 'serviceWorker' in navigator
        && 'PushManager' in window && 'Notification' in window;
    let choice = panel.dataset.choice;
    let connected = panel.dataset.connected === 'true' && supported && Notification.permission === 'granted';

    function remember(value) {
        try {
            if (value) localStorage.setItem(storageKey, 'enabled');
            else localStorage.removeItem(storageKey);
        } catch {
            // The account preference is saved on the server.
        }
    }

    function optedInHere() {
        try {
            return localStorage.getItem(storageKey) === 'enabled';
        } catch {
            return false;
        }
    }

    function updatePanel(message = null) {
        panel.dataset.choice = choice;
        panel.hidden = !isSettings && choice !== '';
        enable.hidden = connected || !supported;
        disable.hidden = choice === 'disabled';
        enable.disabled = false;
        disable.disabled = false;
        status.textContent = message || (
            !supported ? 'Desktop alerts require a supported browser on a secure Gateway address. In-app notifications are available here.'
                : connected ? 'Desktop alerts are on for this browser.'
                    : choice === 'disabled' ? 'You’ll receive notifications in Gateway only.'
                        : 'Get a desktop alert for new Gateway notifications, even when the site is closed.'
        );
    }

    async function savePreference(body) {
        const response = await fetch(panel.dataset.settingsUrl, {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(body),
        });
        if (!response.ok) throw new Error('Unable to save preference');
    }

    async function connect(resume = false) {
        enable.disabled = true;
        disable.disabled = true;
        try {
            const permission = resume ? Notification.permission : await Notification.requestPermission();
            if (permission !== 'granted') {
                updatePanel(permission === 'denied'
                    ? 'This browser has blocked desktop alerts. Allow notifications for Gateway in your browser settings, or keep them in-app only.'
                    : 'Desktop alerts need your browser permission. In-app notifications are available here.');
                return;
            }
            await navigator.serviceWorker.register(panel.dataset.worker);
            const registration = await navigator.serviceWorker.ready;
            let subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                const base64 = panel.dataset.publicKey.replace(/-/g, '+').replace(/_/g, '/');
                const key = Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
                subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
            }
            await savePreference({ ...subscription.toJSON(), enabled: true, resume });
            connected = true;
            choice = 'enabled';
            remember(true);
            updatePanel();
        } catch {
            updatePanel('Desktop alerts could not be enabled on this browser. Try again from Notifications.');
        }
    }

    enable.addEventListener('click', () => connect());
    disable.addEventListener('click', async () => {
        enable.disabled = true;
        disable.disabled = true;
        try {
            await savePreference({ enabled: false });
            connected = false;
            choice = 'disabled';
            remember(false);
            updatePanel();
        } catch {
            updatePanel('Your preference could not be saved. Try again.');
        }
    });

    updatePanel();
    if (!connected && supported && choice === 'enabled' && optedInHere() && Notification.permission === 'granted') {
        connect(true);
    }
}
