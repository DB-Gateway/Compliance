const storageKey = 'gw-cms.company-documents.view';

export function companyFolderView(initialView) {
    const state = {
        viewMode: 'grid',

        restoreView() {
            try {
                const saved = localStorage.getItem(storageKey);
                if (saved === 'grid' || saved === 'list') this.viewMode = saved;
            } catch {
                // Keep the current layout when browser storage is unavailable.
            }
        },

        setView(mode) {
            this.viewMode = mode;
            try {
                localStorage.setItem(storageKey, mode);
            } catch {
                // Switching layouts still works on this page.
            }
        },
    };

    if (initialView === 'list' || initialView === 'grid') {
        state.setView(initialView);
    } else {
        state.restoreView();
    }
    return state;
}
