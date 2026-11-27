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

    function renderEntries(entries) {
        if (!entries.length) {
            const empty = document.createElement('p');
            empty.className = 'gw-notification-empty';
            empty.textContent = 'No notifications yet.';
            list.replaceChildren(empty);
            return;
        }

        const fragment = document.createDocumentFragment();
        for (const item of entries) {
            const link = document.createElement('a');
            link.href = item.action_url || @json(route('notifications.index'));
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

            link.append(title, msg, time);
            fragment.append(link);
        }

        list.replaceChildren(fragment);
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
            renderEntries(entries);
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
