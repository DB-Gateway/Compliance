export function initClickableRows() {
    if (document.documentElement.dataset.clickableRowsInit === 'true') {
        return;
    }

    document.documentElement.dataset.clickableRowsInit = 'true';

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0) {
            return;
        }

        const row = event.target.closest('tr[data-row-href]');
        if (!row) {
            return;
        }

        if (event.target.closest('a, button, input, select, textarea, label, summary, [role="button"], [role="link"], [popover]')) {
            return;
        }

        const selection = window.getSelection?.();
        if (selection && selection.toString().trim() !== '') {
            return;
        }

        const href = row.dataset.rowHref;
        if (!href) {
            return;
        }

        if (event.metaKey || event.ctrlKey) {
            window.open(href, '_blank', 'noopener');
            return;
        }

        window.location.assign(href);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }

        const row = event.target.closest('tr[data-row-href]');
        if (!row || event.target !== row) {
            return;
        }

        const href = row.dataset.rowHref;
        if (!href) {
            return;
        }

        event.preventDefault();
        window.location.assign(href);
    });
}
