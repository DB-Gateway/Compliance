export const draftExit = {
    allowPageExit: false,
    pendingPageExit: null,
    savingBeforeExit: false,
    exitError: '',

    guardExitLink(event) {
        if (this.allowPageExit || !this.isDirty || event.defaultPrevented
            || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        const link = event.target.closest('a[href]');
        if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')
            || !['http:', 'https:'].includes(link.protocol)) return;

        const { origin, pathname, search } = window.location;
        if (link.origin === origin && link.pathname === pathname && link.search === search && link.hash) return;

        event.preventDefault();
        this.requestPageExit(() => window.location.assign(link.href));
    },

    guardExitForm(event) {
        const form = event.target;
        if (this.allowPageExit || !this.isDirty || event.defaultPrevented
            || this.$root.contains(form) || (form.target && form.target !== '_self')) return;

        event.preventDefault();
        this.requestPageExit(() => form.requestSubmit(event.submitter ?? undefined));
    },

    warnBeforeUnload(event) {
        if (this.allowPageExit || !this.isDirty) return;
        event.preventDefault();
        event.returnValue = '';
    },

    requestPageExit(action) {
        if (!this.isDirty) {
            action();
            return;
        }

        const dialog = this.$refs.cancelEntryDialog;
        if (dialog.open) return;
        this.pendingPageExit = action;
        this.exitError = '';
        dialog.showModal();
    },

    cancelPageExit() {
        if (this.savingBeforeExit) return;
        this.pendingPageExit = null;
        this.exitError = '';
        this.$refs.cancelEntryDialog.close();
    },

    saveChangesBeforeExit() {
        return this.autosaveChanges();
    },

    async confirmPageExit(save) {
        const action = this.pendingPageExit;
        if (!action || this.savingBeforeExit) return;
        this.exitError = '';

        if (save && this.isDirty) {
            this.savingBeforeExit = true;
            try {
                await this.saveChangesBeforeExit();
            } finally {
                this.savingBeforeExit = false;
            }
            if (this.isDirty) {
                this.exitError = 'Changes could not be saved. Stay on this page to review them or try saving again.';
                return;
            }
        }

        this.allowPageExit = true;
        this.pendingPageExit = null;
        this.$refs.cancelEntryDialog.close();
        action();
    },
};
