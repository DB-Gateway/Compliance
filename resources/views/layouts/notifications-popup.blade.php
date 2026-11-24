<div class="gw-notifications" id="gw-notifications">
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

    if (!root || !trigger || !panel) return;

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function setPanelOpen(open) {
        panel.hidden = !open;
        trigger.setAttribute('aria-expanded', String(open));
    }

    async function refresh() {
        try {
            const response = await fetch(@json(route('notifications.count')), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (!response.ok) return;
            const data = await response.json();
            const count = Math.max(0, Math.floor(Number(data.unread) || 0));
            badge.hidden = count === 0;
            badge.textContent = count > 99 ? '99+' : String(count);
            trigger.setAttribute('aria-label', count ? `Notifications, ${count} unread` : 'Notifications');
            readAll.disabled = count === 0;

            const entries = Array.isArray(data.notifications) ? data.notifications : [];
            if (!entries.length) {
                const empty = document.createElement('p');
                empty.className = 'gw-notification-empty';
                empty.textContent = 'No notifications yet.';
                list.replaceChildren(empty);
            }
        } catch (_) {
            // Silently defer if network polling is unavailable.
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
        readAll.disabled = true;
        try {
            await fetch(@json(route('notifications.read')), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken() }
            });
            await refresh();
        } catch (_) {
            readAll.disabled = false;
        }
    });

    refresh();
});
</script>
