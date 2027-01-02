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
            <x-ui.button type="button" size="sm" variant="ghost" id="gw-notification-read-all" disabled>Mark all read</x-ui.button>
        </div>
        <div class="gw-notification-tabs" role="tablist" aria-label="Filter notifications" data-ui-tablist>
            <button type="button" role="tab" class="gw-notification-tab is-active" id="gw-notification-tab-all" aria-selected="true" tabindex="0">
                All <span id="gw-notification-tab-all-count">0</span>
            </button>
            <button type="button" role="tab" class="gw-notification-tab" id="gw-notification-tab-unread" aria-selected="false" tabindex="-1">
                Unread <span id="gw-notification-tab-unread-count">0</span>
            </button>
        </div>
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
    const tabAll = document.getElementById('gw-notification-tab-all');
    const tabUnread = document.getElementById('gw-notification-tab-unread');
    const tabAllCount = document.getElementById('gw-notification-tab-all-count');
    const tabUnreadCount = document.getElementById('gw-notification-tab-unread-count');

    if (!root || !trigger || !panel) return;

    let refreshRequest;
    let renderedEntries;
    let allEntries = [];
    let activeTab = 'all';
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
        const visible = activeTab === 'unread' ? entries.filter(item => item.is_unread) : entries;
        const focusedId = document.activeElement?.dataset.notificationId;
        if (!visible.length) {
            const empty = document.createElement('p');
            empty.className = 'gw-notification-empty';
            empty.textContent = activeTab === 'unread' ? "You're all caught up." : 'No notifications yet.';
            list.replaceChildren(empty);
            if (focusedId) trigger.focus();
            return;
        }

        const fragment = document.createDocumentFragment();
        let focusTarget;
        for (const item of visible) {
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

            const dot = document.createElement('span');
            dot.className = item.is_unread ? 'gw-notification-dot is-active' : 'gw-notification-dot';
            if (item.is_unread && item.severity) dot.dataset.severity = item.severity;
            dot.setAttribute('aria-hidden', 'true');

            const content = document.createElement('div');
            content.className = 'gw-notification-item-content';

            const head = document.createElement('div');
            head.className = 'gw-notification-item-head';
            const title = document.createElement('strong');
            title.className = 'gw-notification-item-event';
            title.textContent = item.title || 'Compliance Notification';
            const time = document.createElement('time');
            time.setAttribute('datetime', item.created_at_iso || '');
            time.title = item.created_at_human || '';
            time.textContent = item.created_at_relative || item.created_at_human || '';
            head.append(title, time);

            const msg = document.createElement('div');
            msg.className = 'gw-notification-item-record';
            msg.textContent = item.message || '';

            const meta = document.createElement('div');
            meta.className = 'gw-notification-item-meta';
            if (item.category) {
                const chip = document.createElement('span');
                chip.className = 'gw-notification-chip';
                chip.textContent = item.category;
                meta.append(chip);
            }
            if (item.dealer_name) {
                const dealer = document.createElement('span');
                dealer.className = 'gw-notification-dealer';
                dealer.textContent = item.dealer_name;
                meta.append(dealer);
            }

            content.append(head, msg, meta);
            link.append(dot, content);
            fragment.append(link);
        }

        list.replaceChildren(fragment);
        if (focusedId) (focusTarget || trigger).focus({ preventScroll: true });
    }

    function setTab(next) {
        activeTab = next;
        tabAll?.classList.toggle('is-active', next === 'all');
        tabAll?.setAttribute('aria-selected', String(next === 'all'));
        tabAll?.setAttribute('tabindex', next === 'all' ? '0' : '-1');
        tabUnread?.classList.toggle('is-active', next === 'unread');
        tabUnread?.setAttribute('aria-selected', String(next === 'unread'));
        tabUnread?.setAttribute('tabindex', next === 'unread' ? '0' : '-1');
        renderEntries(allEntries);
    }

    tabAll?.addEventListener('click', () => setTab('all'));
    tabUnread?.addEventListener('click', () => setTab('unread'));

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
        allEntries = entries;
        if (tabAllCount) tabAllCount.textContent = String(entries.length);
        if (tabUnreadCount) tabUnreadCount.textContent = String(count);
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
