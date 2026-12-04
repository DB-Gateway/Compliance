const BADGE_CLASSES = {
    resolved: 'ui-badge ui-badge-resolved',
    info: 'ui-badge ui-badge-info',
    'in-progress': 'ui-badge ui-badge-in-progress',
    danger: 'ui-badge ui-badge-denied',
    neutral: 'ui-badge ui-badge-neutral',
};

function loadEventMap() {
    const script = document.getElementById('audit-events-data');
    if (!script) {
        return {};
    }

    try {
        const parsed = JSON.parse(script.textContent || '{}');
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function setText(dialog, selector, value) {
    const el = dialog.querySelector(selector);
    if (el) {
        el.textContent = value ?? '—';
    }
}

function renderChanges(dialog, changes) {
    const container = dialog.querySelector('[data-audit-changes-wrap]');
    const tbody = dialog.querySelector('[data-audit-changes-body]');
    const emptyNote = dialog.querySelector('[data-audit-changes-empty]');
    if (!container || !tbody || !emptyNote) {
        return;
    }

    tbody.replaceChildren();

    if (!Array.isArray(changes) || changes.length === 0) {
        container.hidden = true;
        emptyNote.hidden = false;
        return;
    }

    container.hidden = false;
    emptyNote.hidden = true;

    for (const item of changes) {
        const tr = document.createElement('tr');
        if (item.changed) {
            tr.className = 'audit-diff-changed';
        }

        const fieldCell = document.createElement('td');
        fieldCell.setAttribute('data-label', 'Field');
        fieldCell.className = 'font-semibold text-[var(--ui-ink-strong)]';
        fieldCell.textContent = item.label || item.key || 'Field';

        const beforeCell = document.createElement('td');
        beforeCell.setAttribute('data-label', 'Previous');
        beforeCell.className = 'break-words text-[var(--ui-ink-muted)]';
        beforeCell.textContent = item.before ?? '—';

        const afterCell = document.createElement('td');
        afterCell.setAttribute('data-label', 'New');
        afterCell.className = 'break-words font-medium text-[var(--ui-ink-strong)]';
        afterCell.textContent = item.after ?? '—';

        tr.append(fieldCell, beforeCell, afterCell);
        tbody.append(tr);
    }
}

function populateDrawer(dialog, eventData) {
    setText(dialog, '#auditEventDrawer-title', eventData.action_label || 'Audit Event Details');
    setText(dialog, '[data-audit-field="reference"]', eventData.reference || '—');
    setText(dialog, '[data-audit-field="module"]', eventData.module || '—');
    setText(dialog, '[data-audit-field="description"]', eventData.description || '—');
    setText(dialog, '[data-audit-field="timestamp"]', `${eventData.timestamp_display || '—'} (${eventData.timezone || 'UTC'})`);
    setText(dialog, '[data-audit-field="actor"]', eventData.actor_username
        ? `${eventData.actor_name} (@${eventData.actor_username})`
        : (eventData.actor_name || 'System / Unknown User'));
    setText(dialog, '[data-audit-field="actor_role"]', eventData.actor_role || 'System / N/A');
    setText(dialog, '[data-audit-field="subject"]', eventData.subject_label || 'None');
    setText(dialog, '[data-audit-field="action_key"]', eventData.action || '—');
    setText(dialog, '[data-audit-field="ip_address"]', eventData.ip_address || 'Not recorded');
    setText(dialog, '[data-audit-field="client_summary"]', eventData.user_agent_summary || 'Not recorded');
    setText(dialog, '[data-audit-field="user_agent_raw"]', eventData.user_agent_raw || 'Not recorded');

    const badge = dialog.querySelector('[data-audit-field="action_badge"]');
    if (badge) {
        badge.className = BADGE_CLASSES[eventData.badge_variant] || BADGE_CLASSES.neutral;
        const dot = document.createElement('span');
        dot.className = 'ui-badge-dot';
        dot.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.textContent = eventData.action_label || 'System Activity';
        badge.replaceChildren(dot, label);
    }

    const copyBtn = dialog.querySelector('[data-audit-copy-ref]');
    if (copyBtn) {
        copyBtn.setAttribute('data-copy-text', eventData.reference || '');
    }

    const status = dialog.querySelector('[data-audit-drawer-status]');
    if (status) {
        status.textContent = '';
    }

    renderChanges(dialog, eventData.changes);
}

export function initAuditLogs() {
    if (typeof document === 'undefined') {
        return;
    }

    const dialog = document.getElementById('auditEventDrawer');
    if (!dialog) {
        return;
    }

    let lastOpener = null;

    document.addEventListener('click', (event) => {
        const copyTrigger = event.target.closest('[data-audit-copy-ref]');
        if (copyTrigger && dialog.contains(copyTrigger)) {
            const status = dialog.querySelector('[data-audit-drawer-status]');
            const ref = copyTrigger.getAttribute('data-copy-text') || '';
            if (status && ref) {
                status.textContent = `Copied ${ref} to clipboard.`;
            }
            return;
        }

        const trigger = event.target.closest('[data-audit-inspect]');
        if (!trigger) {
            return;
        }

        const eventId = trigger.getAttribute('data-audit-inspect');
        const map = loadEventMap();
        const eventData = eventId ? map[eventId] : null;
        if (!eventData) {
            return;
        }

        event.preventDefault();
        lastOpener = trigger;
        populateDrawer(dialog, eventData);

        if (typeof dialog.showModal === 'function' && !dialog.open) {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    });

    dialog.addEventListener('close', () => {
        if (lastOpener && document.contains(lastOpener)) {
            lastOpener.focus();
        }
        lastOpener = null;
    });
}
