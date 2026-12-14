<div class="gw-notifications" id="gw-notifications" data-session-key="{{ hash('sha256', session()->getId().'|'.auth()->id()) }}">
    <button type="button" class="gw-notification-trigger" id="gw-notification-trigger" aria-label="Notifications" aria-haspopup="true" aria-expanded="false" aria-controls="gw-notification-panel">
        <x-icons.bell width="20" height="20" />
        <span class="gw-notification-badge" id="gw-notification-badge" aria-hidden="true" hidden></span>
    </button>
    <section class="gw-notification-panel" id="gw-notification-panel" aria-label="Notifications" hidden>
        <div class="gw-notification-heading">
            <h2>Notifications</h2>
            <button type="button" id="gw-notification-read-all" disabled>Mark all read</button>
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
            link.style.display = 'block';
            link.style.padding = '10px 14px';
            link.style.borderBottom = '1px solid var(--ui-divider, #E8EEF6)';
            link.style.textDecoration = 'none';
            link.style.background = item.is_unread ? 'rgba(36, 107, 253, 0.05)' : '#fff';

            const title = document.createElement('div');
            title.style.fontSize = '12.5px';
            title.style.fontWeight = item.is_unread ? '700' : '600';
            title.style.color = 'var(--ui-ink-strong, #0B2447)';
            title.textContent = item.title || 'Compliance Notification';

            const msg = document.createElement('div');
            msg.style.fontSize = '12px';
            msg.style.color = 'var(--ui-ink-muted, #526482)';
            msg.style.marginTop = '2px';
            msg.textContent = item.message || '';

            const time = document.createElement('div');
            time.style.fontSize = '11px';
            time.style.color = 'var(--ui-ink-subtle, #64748B)';
            time.style.marginTop = '4px';
            time.textContent = item.created_at_human || '';

            link.append(title, msg);
            if (item.dealer_name) {
                const dealer = document.createElement('div');
                dealer.style.fontSize = '12px';
                dealer.style.color = 'var(--ui-ink-muted, #526482)';
                dealer.textContent = `Dealer name · ${item.dealer_name}`;
                link.append(dealer);
            }
            link.append(time);
            fragment.append(link);
        }

        list.replaceChildren(fragment);
        if (focusedId) (focusTarget || trigger).focus({ preventScroll: true });
    }

    async function refresh() {
        if (markingAllRead) return;

        refreshRequest?.abort();
        const request = new AbortController();
        refreshRequest = request;
        try {
            const response = await fetch(@json(route('notifications.count')), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                signal: request.signal
            });
            if (!response.ok) return;
            const data = await response.json();
            if (request.signal.aborted) return;

            const count = Math.max(0, Math.floor(Number(data.unread) || 0));
            badge.hidden = count === 0;
            badge.textContent = count > 99 ? '99+' : String(count);
            trigger.setAttribute('aria-label', count ? `Notifications, ${count} unread` : 'Notifications');
            readAll.disabled = count === 0;

            const entries = Array.isArray(data.notifications) ? data.notifications : [];
            const snapshot = JSON.stringify(entries);
            if (snapshot !== renderedEntries) {
                renderEntries(entries);
                renderedEntries = snapshot;
            }
            const ids = entries.filter(item => item.is_unread).map(item => item.id);
            if (count > 0 && (!seen || count > seen.count || ids.some(id => !seen.ids.includes(id)))) {
                setPanelOpen(true);
            }
            seen = { sessionKey, count, ids };
            try {
                sessionStorage.setItem(storageKey, JSON.stringify(seen));
            } catch (_) {
                // The in-memory snapshot still prevents reopening on every poll.
            }
        } catch (_) {
            // The next refresh retries failed requests.
        } finally {
            if (refreshRequest === request) refreshRequest = undefined;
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

    refresh();
    window.setInterval(() => {
        if (document.visibilityState === 'visible' && !refreshRequest) refresh();
    }, 15000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refresh();
    });
});
</script>
