// GW-CMS Core UI Primitives Controller (Tabs & Popover Dropdown Fallback)
export function initUiPrimitives() {
    if (typeof document === 'undefined') {
        return;
    }

    const activateTab = (tablist, targetTab, { focus = false } = {}) => {
        const container = tablist.closest('[data-ui-tabs], .ui-tabs') || tablist.parentElement;
        const tabs = tablist.querySelectorAll('[role="tab"]');

        tabs.forEach((tab) => {
            const isTarget = tab === targetTab;
            tab.setAttribute('aria-selected', isTarget ? 'true' : 'false');
            tab.setAttribute('tabindex', isTarget ? '0' : '-1');

            const panelKey = tab.getAttribute('data-ui-tab-panel');
            if (panelKey) {
                const panel = document.getElementById(panelKey)
                    || container?.querySelector(`[role="tabpanel"][data-ui-tab-panel="${CSS.escape(panelKey)}"]`);
                if (panel) {
                    panel.hidden = !isTarget;
                }
            }
        });

        if (focus) {
            targetTab.focus();
        }
    };

    document.addEventListener('keydown', (event) => {
        const tab = event.target.closest?.('[data-ui-tablist] [role="tab"]');
        if (!tab || tab.disabled || tab.getAttribute('aria-disabled') === 'true') return;

        const tablist = tab.closest('[data-ui-tablist]');
        const enabledTabs = [...tablist.querySelectorAll('[role="tab"]:not(:disabled):not([aria-disabled="true"])')];
        const index = enabledTabs.indexOf(tab);
        if (index === -1) return;

        const nextByKey = {
            ArrowRight: (index + 1) % enabledTabs.length,
            ArrowLeft: (index - 1 + enabledTabs.length) % enabledTabs.length,
            Home: 0,
            End: enabledTabs.length - 1,
        };
        if (!(event.key in nextByKey)) return;

        event.preventDefault();
        activateTab(tablist, enabledTabs[nextByKey[event.key]], { focus: true });
    });

    document.addEventListener('click', (event) => {
        const tab = event.target.closest?.('[data-ui-tablist] [role="tab"]');
        if (!tab || tab.disabled || tab.getAttribute('aria-disabled') === 'true') return;

        const tablist = tab.closest('[data-ui-tablist]');
        activateTab(tablist, tab);
    });

    if (!globalThis.CSS?.supports?.('position-area: block-end')) {
        document.addEventListener('beforetoggle', (event) => {
            const panel = event.target;
            if (!(panel instanceof HTMLElement) || !panel.matches('[data-ui-dropdown-panel]') || event.newState !== 'open' || !panel.id) return;
            const trigger = document.querySelector(`[popovertarget="${CSS.escape(panel.id)}"]`);
            if (!trigger) return;
            const rect = trigger.getBoundingClientRect();
            const panelWidth = panel.offsetWidth || 192;
            const rawLeft = panel.classList.contains('ui-dropdown-align-end') ? rect.right - panelWidth : rect.left;
            const left = Math.max(8, Math.min(rawLeft, window.innerWidth - panelWidth - 8));
            const top = Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - (panel.offsetHeight || 160) - 8));
            Object.assign(panel.style, { position: 'fixed', inset: 'auto', margin: '0', top: `${top}px`, left: `${left}px` });
        }, true);
    }
}
