export function registerInventoryWorksheet(Alpine) {
    Alpine.data('inventoryWorksheet', (dirty, rows, blank, placeholders, fieldErrors) => ({
        dirty,
        rows,
        blank,
        placeholders,
        fieldErrors,
        rowErrors: {},
        checkRowsOnEdit: false,
        placeholderRow: 0,
        exporting: false,
        pageToast: null,
        toastSequence: 0,

        showToast(variant, message) {
            this.pageToast = { id: ++this.toastSequence, variant, message };
        },

        validationKey(name) {
            return name.replace(/\[([^\]]+)\]/g, '.$1');
        },

        fieldError(key) {
            return this.rowErrors[key] || this.fieldErrors[key]?.[0];
        },

        hasUnitValues(row) {
            return Object.values(row).some(value => String(value ?? '').trim());
        },

        checkVehicleRows() {
            const seen = new Set();
            const errors = {};

            this.rows.forEach((row, index) => {
                if (!this.hasUnitValues(row)) return;

                const chassis = String(row.chassis_number ?? '').trim().replace(/[a-z]/g, letter => letter.toUpperCase());
                const key = `units.${index}.chassis_number`;
                if (!chassis) {
                    errors[key] = `Enter a chassis number for row ${index + 1}.`;
                } else if (seen.has(chassis)) {
                    errors[key] = `Row ${index + 1} repeats a chassis number.`;
                }
                seen.add(chassis);
            });

            this.rowErrors = errors;
        },

        worksheetInput(input) {
            this.dirty = true;
            delete this.fieldErrors[this.validationKey(input.name)];
            if (this.checkRowsOnEdit && input.name.startsWith('units[')) this.checkVehicleRows();
        },

        removeRow(index, minimum, body) {
            this.rows.splice(index, 1);
            if (this.rows.length < minimum) this.rows.push({ ...this.blank });
            this.dirty = true;

            for (const key of Object.keys(this.fieldErrors)) {
                const [, row] = key.match(/^units\.(\d+)\./) ?? [];
                if (Number(row) >= index) delete this.fieldErrors[key];
            }
            if (this.checkRowsOnEdit) this.checkVehicleRows();
            this.$nextTick(() => body.rows[Math.min(index, this.rows.length - 1)].querySelector('input').focus());
        },

        showValidationToast(event) {
            event.preventDefault();
            const field = event.target;
            this.fieldErrors[this.validationKey(field.name)] = [field.validationMessage];
            if (field !== event.currentTarget.querySelector('input:invalid')) return;

            field.focus();
            this.showToast('warning', field.validationMessage);
        },

        validateWorksheet(event) {
            this.checkRowsOnEdit = true;
            this.checkVehicleRows();
            const firstRowError = Object.values(this.rowErrors)[0];
            if (!firstRowError) return;

            event.preventDefault();
            this.$nextTick(() => this.focusInvalidField());
            this.showToast('warning', firstRowError);
        },

        focusInvalidField() {
            this.$refs.worksheet.querySelector('input[aria-invalid="true"]')?.focus();
        },

        async exportPdf(form) {
            if (this.dirty || this.exporting) return;

            const fallback = 'Could not preview the PDF. Please try again.';
            this.exporting = true;
            this.pageToast = null;

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                });

                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/pdf')) {
                    const result = await response.json().catch(() => ({}));
                    const validation = Object.values(result.errors ?? {}).flat().join(' ');
                    if (response.status === 422) {
                        Object.assign(this.fieldErrors, result.errors);
                        this.$nextTick(() => this.focusInvalidField());
                    }
                    this.showToast(
                        response.status === 422 ? 'warning' : 'error',
                        validation || (response.status === 409 ? result.message : '') || fallback,
                    );
                    return;
                }

                const fileName = response.headers.get('Content-Disposition')?.match(/filename="([^"]+)"/)?.[1];
                this.$dispatch('company-document-preview', {
                    title: 'Inventory of Unsold Motor Vehicles',
                    file_name: fileName || 'Unsold-Units.pdf',
                    blob: await response.blob(),
                });
            } catch {
                this.showToast('error', fallback);
            } finally {
                this.exporting = false;
            }
        },
    }));
}
