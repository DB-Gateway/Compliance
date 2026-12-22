<div class="gw-notifications" id="gw-notifications" data-session-key="{{ hash('sha256', session()->getId().'|'.auth()->id()) }}">
    <button type="button" class="gw-notification-trigger" id="gw-notification-trigger" aria-label="Notifications" aria-haspopup="true" aria-expanded="false" aria-controls="gw-notification-panel">
        <x-icons.bell width="20" height="20" />
        <span class="gw-notification-badge" id="gw-notification-badge" aria-hidden="true" hidden></span>
    </button>
    <section class="gw-notification-panel" id="gw-notification-panel" aria-label="Notifications" hidden>
        <div class="gw-notification-heading">
            <div>
                <h2>Notifications</h2>
                <p id="gw-notification-summary">You're all caught up</p>
            </div>
            <x-ui.button type="button" size="sm" variant="ghost" id="gw-notification-read-all" disabled>Mark all as read</x-ui.button>
        </div>
        <template id="gw-notification-icon"><x-icons.bell width="17" height="17" /></template>
        <div class="gw-notification-list" id="gw-notification-list" aria-live="polite">
            <p class="gw-notification-empty">No notifications yet.</p>
        </div>
        <a class="gw-notification-footer" href="{{ route('notifications.index') }}">View all notifications</a>
    </section>
    <form id="gw-notification-read-item" method="POST" hidden>
        @csrf
    </form>
</div>
<div class="gw-notification-toast" id="gw-notification-toast" role="status" aria-live="polite" hidden></div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('gw-notifications');
    const trigger = document.getElementById('gw-notification-trigger');
    const panel = document.getElementById('gw-notification-panel');
    const badge = document.getElementById('gw-notification-badge');
    const list = document.getElementById('gw-notification-list');
    const summary = document.getElementById('gw-notification-summary');
    const iconTemplate = document.getElementById('gw-notification-icon');
    const readAll = document.getElementById('gw-notification-read-all');
    const readItem = document.getElementById('gw-notification-read-item');

    if (!root || !trigger || !panel) return;

    let refreshRequest;
    let renderedEntries;
    let markingAllRead = false;
    const sessionKey = root.dataset.sessionKey;
    const storageKey = 'gw-notification-panel-seen';
    let seen;
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (saved?.sessionKey === sessionKey && Array.isArray(saved.ids)) seen = saved;
    } catch (_) {
        // Keep tracking arrivals on this page when browser storage is unavailable.
    }

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function setPanelOpen(open) {
        panel.hidden = !open;
        trigger.setAttribute('aria-expanded', String(open));
    }

    function renderEntries(entries) {
        const focusedId = document.activeElement?.dataset.notificationId;
        if (!entries.length) {
            const empty = document.createElement('p');
            empty.className = 'gw-notification-empty';
            empty.textContent = 'No notifications yet.';
            list.replaceChildren(empty);
            if (focusedId) trigger.focus();
            return;
        }

        const fragment = document.createDocumentFragment();
        let focusTarget;
        for (const item of entries) {
            const link = document.createElement('a');
            link.href = item.action_url || @json(route('notifications.index'));
            link.dataset.notificationId = item.id;
            if (item.id === focusedId) focusTarget = link;
            if (item.is_unread && item.read_url) {
                link.addEventListener('click', (event) => {
                    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    readItem.action = item.read_url;
                    readItem.requestSubmit();
                });
            }
            link.className = item.is_unread ? 'gw-notification-item is-unread' : 'gw-notification-item';

            const icon = document.createElement('span');
            icon.className = 'gw-notification-item-icon';
            icon.setAttribute('aria-hidden', 'true');
            if (iconTemplate?.content) icon.append(iconTemplate.content.cloneNode(true));

            const content = document.createElement('div');
            content.className = 'gw-notification-item-content';
            const meta = document.createElement('div');
            meta.className = 'gw-notification-item-meta';
            const category = document.createElement('span');
            category.textContent = [item.category, item.dealer_name].filter(Boolean).join(' · ');
            const time = document.createElement('time');
            time.setAttribute('datetime', item.created_at_iso || '');
            time.title = item.created_at_human || '';
            time.textContent = item.created_at_relative || item.created_at_human || '';
            meta.append(category, time);

            const title = document.createElement('strong');
            title.className = 'gw-notification-item-event';
            title.textContent = item.title || 'Compliance Notification';
            if (item.is_unread) {
                const dot = document.createElement('span');
                dot.className = 'gw-notification-item-unread';
                dot.setAttribute('role', 'img');
                dot.setAttribute('aria-label', 'Unread');
                title.append(dot);
            }

            const msg = document.createElement('div');
            msg.className = 'gw-notification-item-record';
            msg.textContent = item.message || '';

            content.append(title, msg, meta);
            link.append(icon, content);
            fragment.append(link);
        }

        list.replaceChildren(fragment);
        if (focusedId) (focusTarget || trigger).focus({ preventScroll: true });
    }

    const context = () => document.querySelector?.('[data-dnd-record]');
    const channelName = 'gateway-notifications:' + sessionKey + ':' + (context()?.dataset.dndRecord ?? '');
    let channel;
    let receivedAt = 0;
    let lastRequestAt = 0;
    if (sessionKey && window.BroadcastChannel && window.navigator?.locks) {
        try {
            channel = new window.BroadcastChannel(channelName);
            channel.onmessage = ({ data: message }) => {
                if (markingAllRead || refreshRequest || document.visibilityState !== 'visible') return;
                if (message.started < lastRequestAt || message.version !== context()?.dataset.dndReadVersion) return;
                applySnapshot(message.payload, context());
                receivedAt = Date.now();
            };
        } catch (_) {
            // Independent polling remains available when browser storage is restricted.
        }
    }

    function poll() {
        if (document.visibilityState !== 'visible' || refreshRequest || markingAllRead) return;
        if (!channel) return refresh();
        if (Date.now() - receivedAt < 14000) return;
        const lock = channelName + ':' + (context()?.dataset.dndReadVersion ?? '');
        return window.navigator.locks.request(lock, { ifAvailable: true }, owner => {
            if (owner && !refreshRequest && Date.now() - receivedAt >= 14000) return refresh(true);
        }).catch(() => refresh());
    }

    async function refresh(share = false) {
        if (markingAllRead) return;

        refreshRequest?.abort();
        const request = new AbortController();
        refreshRequest = request;
        const busyTimer = setTimeout(() => trigger.setAttribute('aria-busy', 'true'), 450);
        try {
            lastRequestAt = Date.now();
            const record = context();
            const version = record?.dataset.dndReadVersion;
            const query = record
                ? '?dnd_record=' + encodeURIComponent(record.dataset.dndRecord)
                    + '&dnd_read_version=' + encodeURIComponent(record.dataset.dndReadVersion ?? '')
                : '';
            const response = await fetch(@json(route('notifications.count')) + query, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                signal: request.signal
            });
            if (!response.ok) return;
            const data = await response.json();
            if (request.signal.aborted) return;
            applySnapshot(data, record);
            if (share === true) channel?.postMessage({ payload: data, version, started: lastRequestAt });
        } catch (_) {
            // The next refresh retries failed requests.
        } finally {
            clearTimeout(busyTimer);
            if (refreshRequest === request) {
                refreshRequest = undefined;
                trigger.removeAttribute('aria-busy');
            }
        }
    }

    function applySnapshot(data, record) {
        if (record && Array.isArray(data.dnd_reads)) {
            record.dataset.dndReadVersion = data.dnd_read_version;
            document.dispatchEvent(new CustomEvent('dnd:reads', { detail: data.dnd_reads }));
        }

        const count = Math.max(0, Math.floor(Number(data.unread) || 0));
        badge.hidden = count === 0;
        badge.textContent = count > 99 ? '99+' : String(count);
        summary.textContent = count ? `${count} unread` : "You're all caught up";
        trigger.setAttribute('aria-label', count ? `Notifications, ${count} unread` : 'Notifications');
        readAll.disabled = count === 0;

        const entries = Array.isArray(data.notifications) ? data.notifications : [];
        const snapshot = JSON.stringify(entries);
        if (snapshot !== renderedEntries) {
            renderEntries(entries);
            renderedEntries = snapshot;
        }
        const ids = entries.filter(item => item.is_unread).map(item => item.id);
        const desktopPrompt = document.getElementById('gw-desktop-alerts');
        const choosingDesktopAlerts = desktopPrompt?.dataset.choice === '' && !desktopPrompt.hidden;
        if (!choosingDesktopAlerts && count > 0 && (!seen || count > seen.count || ids.some(id => !seen.ids.includes(id)))) {
            setPanelOpen(true);
        }
        seen = { sessionKey, count, ids };
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(seen));
        } catch (_) {
            // The in-memory snapshot still prevents reopening on every poll.
        }
    }

    trigger.addEventListener('click', () => {
        const open = panel.hidden;
        setPanelOpen(open);
        if (open) refresh();
    });

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target) && !panel.hidden) {
            setPanelOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            setPanelOpen(false);
            trigger.focus();
        }
    });

    readAll.addEventListener('click', async () => {
        markingAllRead = true;
        readAll.disabled = true;
        refreshRequest?.abort();
        try {
            await fetch(@json(route('notifications.read')), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() }
            });
        } catch (_) {
            // Refresh the badge and list from the server after a failed request.
        } finally {
            markingAllRead = false;
            readAll.disabled = false;
            await refresh();
        }
    });

    document.addEventListener('notifications:refresh', refresh);
    refresh();
    window.setInterval(poll, 15000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refresh();
    });
});
</script>
