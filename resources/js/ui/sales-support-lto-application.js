export function registerSalesSupportLtoApplication(Alpine) {
    Alpine.data('salesSupportLtoApplication', (sections, initial) => ({
        sections, saved: initial, dirty: {}, notice: '', activeSection: Object.keys(sections)[0],

        status(id) {
            const items = this.sections[id];
            if (items.some(key => this.dirty[key])) return 'In progress';
            if (items.every(key => this.saved[key])) return 'Completed';
            return items.some(key => this.saved[key]) ? 'In progress' : 'Not started';
        },

        get ready() {
            return Object.values(this.sections).filter(items => items.every(key => this.saved[key])).length;
        },

        get percent() {
            return Math.round(this.ready * 100 / Object.keys(this.sections).length);
        },

        focusSection(id) {
            const panel = document.getElementById('section-' + id);
            this.activeSection = id;
            panel.focus({ preventScroll: true });
            panel.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        },
    }));

    Alpine.data('ltoDocumentGroup', () => ({
        savingGroup: false,
        groupMessage: '',

        async saveSelectedDocuments(group) {
            if (this.savingGroup) return;
            const forms = Array.from(group.querySelectorAll('[data-shared-save-item]'))
                .filter(form => form.querySelector('input[type=file]').files.length > 0);
            if (!forms.length) {
                this.groupMessage = 'Choose a file to upload.';
                return;
            }

            this.savingGroup = true;
            this.groupMessage = '';
            const saves = [];
            for (const form of forms) {
                form.dispatchEvent(new CustomEvent('lto-save-document', { detail: saves }));
            }
            try {
                const results = await Promise.all(saves);
                const savedCount = results.filter(Boolean).length;
                if (savedCount === forms.length) {
                    this.notice = this.percent === 100 ? 'All seven sections are ready.' : 'Selected documents saved.';
                } else {
                    this.groupMessage = savedCount > 0
                        ? 'Some documents were saved. Check the errors below each remaining upload.'
                        : 'Check the errors below your uploads and try again.';
                }
            } finally {
                this.savingGroup = false;
            }
        },
    }));

    Alpine.data('ltoItem', (key, initial, defaults) => ({
        editing: !initial, busy: false, error: '', picked: '',
        values: { ...defaults, ...initial?.fields },

        clearAttachment(clearDirty) {
            document.getElementById('lto-' + key).value = '';
            this.picked = '';
            if (clearDirty) this.dirty[key] = false;
        },

        cancel(form) {
            form.querySelector('input[type=file]').value = '';
            this.values = { ...defaults, ...this.saved[key]?.fields };
            this.picked = '';
            this.dirty[key] = false;
            this.editing = !this.saved[key];
            this.error = '';
        },

        async save(form, announce = true) {
            if (this.busy || !form.reportValidity()) return;
            const payload = new FormData(form);
            if (!this.picked) payload.delete('attachments[]');
            payload.set('version', this.saved[key]?.version ?? 0);
            this.busy = true;
            this.error = '';
            this.notice = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: payload, headers: { Accept: 'application/json' },
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.version) {
                    this.error = Object.values(data.errors ?? {}).flat().join(' ') ||
                        (response.status === 409 ? data.message : 'Could not save. Check your session and try again.');
                    return;
                }
                this.saved[key] = data;
                this.values = { ...defaults, ...data.fields };
                form.querySelector('input[type=file]').value = '';
                this.picked = '';
                this.editing = false;
                this.dirty[key] = false;
                if (announce) {
                    this.notice = this.percent === 100 ? 'All seven sections are ready.' : 'Changes saved.';
                }
                return true;
            } catch {
                this.error = 'Could not reach the server. Your changes are still here.';
            } finally {
                this.busy = false;
            }
        },
    }));
}
