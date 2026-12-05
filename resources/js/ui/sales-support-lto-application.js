function itemValues(key, defaults, savedFields) {
    if (key !== 'signed-form') return { ...defaults, ...savedFields };

    return Object.fromEntries(Object.entries(defaults).map(([name, fallback]) => {
        const value = savedFields?.[name] ?? fallback;
        return [name, name === 'email' || name === 'date' ? value : value.toUpperCase()];
    }));
}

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
        values: itemValues(key, defaults, initial?.fields),

        capitalizeField(event) {
            const input = event.target;
            const name = input.dataset.uppercaseField;
            if (!name || event.isComposing) return;
            const original = input.value;
            const uppercase = original.toUpperCase();
            if (uppercase === original) return;
            const start = original.slice(0, input.selectionStart).toUpperCase().length;
            const end = original.slice(0, input.selectionEnd).toUpperCase().length;
            input.value = uppercase;
            input.setSelectionRange(start, end);
            this.values[name] = uppercase;
        },

        clearAttachment(clearDirty) {
            const input = document.getElementById('lto-' + key);
            if (input) input.value = '';
            this.picked = '';
            if (clearDirty) this.dirty[key] = false;
        },

        cancel(form) {
            const input = form.querySelector('input[type=file]');
            if (input) input.value = '';
            this.values = itemValues(key, defaults, this.saved[key]?.fields);
            this.picked = '';
            this.dirty[key] = false;
            this.editing = !this.saved[key];
            this.error = '';
        },

        async exportPrintable(form, url) {
            if (this.busy || !form.reportValidity()) return;
            this.busy = true;
            this.error = '';
            this.notice = '';
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': form.elements._token.value,
                    },
                    body: JSON.stringify({ fields: this.values }),
                });
                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/pdf')) {
                    const data = await response.json().catch(() => ({}));
                    this.error = Object.values(data.errors ?? {}).flat().join(' ') ||
                        (response.status === 403 && data.message ? data.message : 'Could not generate the printable PDF.');
                    return;
                }
                this.$dispatch('company-document-preview', {
                    title: 'Printable LTO Application',
                    file_name: response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1] || 'LTO-New-Application.pdf',
                    blob: await response.blob(),
                });
            } catch {
                this.error = 'Could not preview the printable PDF. Please try again.';
            } finally {
                this.busy = false;
            }
        },

        async save(form, announce = true) {
            if (this.busy || !form.reportValidity()) return;
            const printable = key === 'signed-form';
            const payload = printable ? new FormData() : new FormData(form);
            if (printable) {
                const signedFile = form.querySelector('input[type=file]').files[0];
                if (!signedFile) return;
                payload.set('_token', form.elements._token.value);
                payload.set('fields', JSON.stringify(this.values));
                payload.set('attachments[]', signedFile);
            } else if (!this.picked) {
                payload.delete('attachments[]');
            }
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
                        ([403, 409].includes(response.status) && data.message ? data.message : 'Could not save. Check your session and try again.');
                    return;
                }
                this.saved[key] = data;
                this.values = itemValues(key, defaults, data.fields);
                const input = form.querySelector('input[type=file]');
                if (input) input.value = '';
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
