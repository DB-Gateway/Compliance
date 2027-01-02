import { formatDisplayDateUtc, parseIsoDate } from './lease-escalation.js';
import { sendSave } from './workspace-feedback.js';

function readChecklistActivity(storageKey) {
    if (!storageKey) return [];
    try {
        const stored = JSON.parse(window.localStorage.getItem(storageKey));
        return Array.isArray(stored) ? stored.filter(entry => typeof entry === 'string') : [];
    } catch {
        return [];
    }
}

export function registerSitePermitsWorkspace(Alpine) {
    Alpine.data('sitePermitsWorkspace', (config) => ({
        steps: config.steps || [],
        activeLifecycleStep: config.initialActiveStep || 'business-permit',
        bpReady: Boolean(config.bpReady),
        objectUrls: new Map(),
        startedChecklistDocuments: readChecklistActivity(config.checklistStorageKey),

        toast: {
            visible: false,
            title: '',
            message: '',
            tone: 'success',
        },
        toastTimer: null,
        savingPermitKey: '',
        savingDenr: false,

        readonlyClickPanelId: '',
        readonlyClickCount: 0,
        readonlyClickTimer: null,
        editHighlightTimer: null,

        savingDecision: false,
        decisionError: '',
        decisionErrorRow: '',

        showToast(title, message = '', tone = 'success') {
            clearTimeout(this.toastTimer);
            this.toast = { visible: true, title, message, tone };
            this.toastTimer = setTimeout(() => {
                this.toast.visible = false;
            }, 4500);
        },

        dismissToast() {
            clearTimeout(this.toastTimer);
            this.toast.visible = false;
        },

        startChecklistDocument(event, sectionId, documentKey) {
            if (!event.target.matches('input:not([type="hidden"]):enabled, select:enabled, textarea:enabled, button[data-choice]:enabled')) return;
            const entry = `${sectionId}:${documentKey}`;
            if (this.startedChecklistDocuments.includes(entry)) return;

            const storageKey = config.checklistStorageKey;
            this.startedChecklistDocuments = [...new Set([
                ...readChecklistActivity(storageKey), ...this.startedChecklistDocuments, entry,
            ])];
            if (storageKey) {
                try {
                    window.localStorage.setItem(storageKey, JSON.stringify(this.startedChecklistDocuments));
                } catch {
                    // The checklist can still reflect activity on this page.
                }
            }
        },

        checklistStatus(status, sectionId, documentKey) {
            const hasStarted = documentKey
                ? this.startedChecklistDocuments.includes(`${sectionId}:${documentKey}`)
                : this.startedChecklistDocuments.some(entry => entry.startsWith(`${sectionId}:`));
            return status === 'not-started' && hasStarted ? 'pending' : status;
        },

        businessPermitStatus(recordedStatus) {
            if (recordedStatus === 'issued') return 'issued';
            if (!this.bpReady) return 'locked';
            return this.checklistStatus(recordedStatus, 'business-permit');
        },

        editPermitPanel(panel) {
            this.resetReadonlyClicks();
            for (const form of panel.querySelectorAll('.pl-permit-form')) {
                Alpine.$data(form).editing = true;
            }
        },

        resetReadonlyClicks() {
            clearTimeout(this.readonlyClickTimer);
            this.readonlyClickTimer = null;
            this.readonlyClickPanelId = '';
            this.readonlyClickCount = 0;
        },

        highlightEditButton(editBtn) {
            if (!editBtn) return;
            for (const el of document.querySelectorAll('.is-edit-highlighted')) {
                el.classList.remove('is-edit-highlighted');
            }
            clearTimeout(this.editHighlightTimer);

            void editBtn.offsetWidth;
            editBtn.classList.add('is-edit-highlighted');

            const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            editBtn.scrollIntoView({
                behavior: prefersReduced ? 'auto' : 'smooth',
                block: 'nearest',
            });

            this.editHighlightTimer = setTimeout(() => {
                editBtn.classList.remove('is-edit-highlighted');
            }, 2200);
        },

        handleReadonlyClick(event) {
            const form = event.target.closest('.pl-permit-form.is-readonly:not(.is-locked)');
            if (!form) return;
            if (event.target.closest('a, button:not(:disabled), [data-permit-validation], .pl-permit-actions-end')) return;

            const panel = form.closest('.ui-panel');
            if (!panel) return;

            const editBtn = panel.querySelector('.pl-permit-panel-edit button, [data-permit-edit-button]');
            if (!editBtn || editBtn.disabled) return;

            if (this.readonlyClickPanelId !== panel.id) {
                this.resetReadonlyClicks();
                this.readonlyClickPanelId = panel.id;
            }

            clearTimeout(this.readonlyClickTimer);
            this.readonlyClickCount += 1;
            this.readonlyClickTimer = setTimeout(() => {
                this.resetReadonlyClicks();
            }, 3000);

            if (this.readonlyClickCount >= 2) {
                this.showToast('Section is read-only', 'Click the Edit button to make changes.', 'warning');
                this.highlightEditButton(editBtn);
                this.resetReadonlyClicks();
            }
        },

        resetPermitForm(form, editing = !Alpine.$data(form).hasSavedPermit) {
            const state = Alpine.$data(form);
            const input = form.elements.permit_file;
            form.reset();
            input.required = !state.hasStoredFile;
            this.clearLocalPreview(input.id);
            state.expiry = form.elements.expiry_date?.defaultValue || '';
            state.starRating = state.savedStarRating || '';
            state.pickedFile = state.savedFile;
            state.keepExisting = state.hasStoredFile;
            state.editing = editing;
            form.querySelector('[data-permit-validation]')?.remove();
            for (const err of form.querySelectorAll('[data-client-field-error]')) err.remove();
            for (const field of form.elements) {
                if (field.willValidate) {
                    field.setAttribute('aria-invalid', 'false');
                    this.syncFieldErrorDescribedBy(field, null, false);
                }
            }
        },

        cancelDenrEdits(panel) {
            const startNew = !panel.querySelector('form[data-saved-permit]');
            for (const form of panel.querySelectorAll('.pl-permit-form:not(.is-readonly)')) {
                this.resetPermitForm(form, startNew);
            }
        },

        async submitDenrPanel(panel) {
            if (this.savingDenr || this.savingPermitKey) return;
            const changed = [...panel.querySelectorAll('.pl-permit-form:not(.is-readonly)')].filter(form => {
                const { hasStoredFile, keepExisting } = Alpine.$data(form);
                return [...form.querySelectorAll('input:not([type="hidden"]):enabled')].some(input => {
                    if (input.type === 'file') return input.files.length > 0 || (hasStoredFile && !keepExisting);
                    if (input.type === 'checkbox') return input.checked !== input.defaultChecked;
                    return input.value !== input.defaultValue;
                });
            });

            if (!changed.length) {
                this.showToast('No changes to save', 'Enter the details or choose a file for a DENR certificate.', 'warning');
                return;
            }
            if (!changed.every(form => form.reportValidity())) return;

            this.dismissToast();
            this.savingDenr = true;
            const wasBpReady = this.bpReady;
            let saved = 0;
            let notice = '';
            try {
                for (const form of changed) {
                    if (!await this.savePermitForm(form, 'denr', form.elements.permit_type.value, true)) {
                        if (saved) this.showToast('Some DENR changes saved', this.toast.message || 'Review the remaining certificates and try again.', 'warning');
                        return;
                    }
                    saved++;
                    if (this.toast.visible && this.toast.tone === 'warning') notice = this.toast.message;
                }

                for (const form of panel.querySelectorAll('.pl-permit-form')) {
                    Alpine.$data(form).editing = false;
                }
                if (notice) {
                    this.showToast('Saved with notice', notice, 'warning');
                } else if (!wasBpReady && this.bpReady) {
                    this.showToast('Business Permit unlocked', 'All checklist requirements are complete. You can now fill out and upload the Business Permit.', 'success');
                } else {
                    this.showToast('DENR changes saved', '', 'success');
                }
            } finally {
                this.savingDenr = false;
            }
        },

        submitPermitForm(event, sectionId, permitKey) {
            if (this.savingDenr) return;
            return this.savePermitForm(event.currentTarget, sectionId, permitKey);
        },

        async savePermitForm(form, sectionId, permitKey, grouped = false) {
            if (!form || this.savingPermitKey) return false;
            if (!grouped && !form.reportValidity()) return false;

            const submitBtn = form.querySelector('button[type="submit"]');
            const label = submitBtn?.querySelector('.ui-btn-label');
            const originalLabel = label?.textContent.trim();
            const isBusinessPermit = sectionId === 'business-permit';
            this.savingPermitKey = permitKey || sectionId;
            if (submitBtn) {
                submitBtn.disabled = true;
                if (label) label.textContent = 'Saving…';
            }

            try {
                const response = await sendSave(form.action, {
                    method: 'POST',
                    headers: {
                        Accept: isBusinessPermit ? 'text/html' : 'application/json, text/html',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                }, form, submitBtn);

                if (response.status === 422 && response.headers.get('Content-Type')?.includes('application/json')) {
                    const { message } = await response.json();
                    this.showToast('Action required', message || 'Please check your entries and try again.', 'warning');
                    return false;
                }

                const html = await response.text();
                const updated = new DOMParser().parseFromString(html, 'text/html');
                const nextSection = updated.getElementById('section-' + sectionId);

                if (!response.ok || !nextSection) {
                    this.showToast('Could not save permit', 'Please check your entries and try again.', 'warning');
                    return false;
                }

                const packageError = isBusinessPermit && nextSection.querySelector('[data-business-permit-error]');
                if (packageError) {
                    this.showToast('Action required', packageError.textContent.trim(), 'warning');
                    return false;
                }

                // Do not replace local file inputs with the server's empty controls on rejection.
                const serverError = nextSection.querySelector('.ui-alert-error, [data-toast-variant="error"]');
                if (serverError) {
                    this.showToast('Action required', serverError.textContent.trim() || 'Check the highlighted fields.', 'warning');
                    return false;
                }

                // Keep sibling forms mounted so their pending edits and selected files survive.
                const permitRegions = grouped || nextSection.querySelectorAll('.pl-permit-subpart').length > 1
                    ? ['permit-item-' + permitKey, 'permit-panel-actions-' + sectionId]
                    : ['section-' + sectionId];
                const regions = isBusinessPermit
                    ? ['bp-record-controls', 'bp-checklist-status', 'permits-lifecycle-rail']
                    : [...permitRegions, 'bp-checklist-status', 'bp-tab-progress', 'permits-lifecycle-rail'];
                for (const id of regions) {
                    const currentEl = document.getElementById(id);
                    const nextEl = updated.getElementById(id);
                    if (currentEl && nextEl) {
                        currentEl.replaceWith(nextEl);
                    }
                }

                const justUnlocked = !isBusinessPermit && this.syncBusinessPermitLockState(updated);

                const nextStepsEl = updated.querySelector('[data-permit-steps]');
                if (nextStepsEl) {
                    this.steps = JSON.parse(nextStepsEl.dataset.permitSteps);
                }
                this.activeLifecycleStep = sectionId;

                const serverWarning = updated.querySelector('.pl-permit-page > .ui-alert-warning, .pl-permit-page > [data-toast-variant="warning"] [data-toast-content]');
                const serverSuccess = updated.querySelector('.pl-permit-page > .ui-alert-success, .pl-permit-page > [data-toast-variant="success"] [data-toast-content]');

                if (serverWarning) {
                    this.showToast('Saved with notice', serverWarning.textContent.trim(), 'warning');
                } else if (justUnlocked && !grouped) {
                    this.showToast('Business Permit unlocked', 'All checklist requirements are complete. You can now fill out and upload the Business Permit.', 'success');
                } else if (!grouped) {
                    this.showToast('Saved', serverSuccess ? serverSuccess.textContent.trim() : 'Permit changes saved.', 'success');
                }
                return true;
            } catch (error) {
                this.showToast('Save failed', error?.message || 'Could not save changes. Please try again.', 'warning');
                return false;
            } finally {
                this.savingPermitKey = '';
                if (submitBtn && submitBtn.isConnected) {
                    submitBtn.disabled = false;
                    if (label) label.textContent = originalLabel;
                }
            }
        },

        formatDealerDate(value) {
            const date = parseIsoDate(value);
            return date ? formatDisplayDateUtc(date) : '';
        },

        focusLifecycleStep(stepId, anchorId) {
            if (this.readonlyClickPanelId && this.readonlyClickPanelId !== `section-${stepId}`) {
                this.resetReadonlyClicks();
            }
            this.activeLifecycleStep = stepId;
            if (!anchorId) return;
            const target = document.getElementById(anchorId);
            if (!target) return;
            const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            target.scrollIntoView({
                behavior: prefersReduced ? 'auto' : 'smooth',
                block: 'center',
            });
        },

        previewPermitFile(inputId, serverPreviewUrl, serverDownloadUrl, title, fallbackFileName) {
            const input = inputId ? document.getElementById(inputId) : null;
            const localFile = input?.files?.[0] || null;
            if (localFile) {
                const previousUrl = this.objectUrls.get(inputId);
                if (previousUrl) {
                    URL.revokeObjectURL(previousUrl);
                }
                const blobUrl = URL.createObjectURL(localFile);
                this.objectUrls.set(inputId, blobUrl);
                window.dispatchEvent(new CustomEvent('company-document-preview', {
                    detail: {
                        title,
                        file_name: localFile.name,
                        preview_url: blobUrl,
                        download_url: blobUrl,
                    },
                }));
                return;
            }

            if (serverPreviewUrl) {
                window.dispatchEvent(new CustomEvent('company-document-preview', {
                    detail: {
                        title,
                        file_name: fallbackFileName || title,
                        preview_url: serverPreviewUrl,
                        download_url: serverDownloadUrl || serverPreviewUrl,
                    },
                }));
            }
        },

        clearLocalPreview(inputId) {
            const previousUrl = this.objectUrls.get(inputId);
            if (previousUrl) {
                URL.revokeObjectURL(previousUrl);
                this.objectUrls.delete(inputId);
            }
        },

        syncBusinessPermitLockState(updated) {
            const controls = document.getElementById('bp-record-controls');
            const nextControls = controls ? updated.getElementById(controls.id) : null;
            const ready = nextControls?.dataset.ready;
            if (!controls || ready === undefined) {
                return false;
            }

            const wasReady = this.bpReady;
            const isNowReady = ready === '1';
            this.bpReady = isNowReady;
            controls.dataset.ready = ready;

            return !wasReady && isNowReady;
        },

        async saveChecklistDecision(event, row) {
            if (this.savingDecision) return;

            const form = event.currentTarget;
            this.savingDecision = true;
            this.decisionErrorRow = '';
            try {
                const response = await sendSave(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new FormData(form),
                }, form, event.submitter);
                if (!response.ok) {
                    const result = await response.json().catch(() => ({}));
                    throw new Error(result.message || 'Could not save the change. Please try again.');
                }

                // The redirect contains the same server-evaluated state as a normal form submission.
                const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
                if (!updated.getElementById('permits-lifecycle-rail')) throw new Error('Unable to confirm the update. Check your session and try again.');
                const restoreFocus = row.contains(document.activeElement) || document.activeElement === document.body;
                for (const element of document.querySelectorAll('.pl-permits-main [id^="section-"], .pl-permits-main [id^="permit-item-"]')) {
                    if (!updated.getElementById(element.id)) element.remove();
                }
                const regions = ['bp-checklist-status', 'bp-tab-progress', 'permits-lifecycle-rail'];
                if (row.dataset.section !== 'business-permit') {
                    regions.unshift('section-' + row.dataset.section);
                }
                for (const id of regions) {
                    const currentEl = document.getElementById(id);
                    const nextEl = updated.getElementById(id);
                    if (currentEl && nextEl) {
                        currentEl.replaceWith(nextEl);
                    }
                }
                const nextStepsEl = updated.querySelector('[data-permit-steps]');
                if (nextStepsEl) {
                    this.steps = JSON.parse(nextStepsEl.dataset.permitSteps);
                }

                const justUnlocked = this.syncBusinessPermitLockState(updated);
                if (restoreFocus) {
                    this.$nextTick(() => document.getElementById(row.id)?.querySelector('button[type="submit"]')?.focus({ preventScroll: true }));
                }
                if (justUnlocked) {
                    this.showToast('Business Permit unlocked', 'All checklist requirements are complete. You can now fill out and upload the Business Permit.', 'success');
                } else {
                    this.showToast('Checklist updated', 'Business Permit requirements synced.', 'success');
                }
            } catch (error) {
                this.decisionError = error.message || 'Could not save the change. Please try again.';
                this.decisionErrorRow = row.id;
            } finally {
                this.savingDecision = false;
            }
        },

        // Baseline upload modal state (existing operating site / admin)
        permitType: config.defaultPermitType || 'lease_contract',

        // Same-site address confirmation modal state
        confirmAction: '',
        confirmTitle: '',
        confirmPrintedAddress: '',

        fieldErrorId(field) {
            return `${field.id || field.name || 'field'}-client-error`;
        },

        syncFieldErrorDescribedBy(field, errorId, shown) {
            const targetId = errorId || this.fieldErrorId(field);
            const ids = (field.getAttribute('aria-describedby') || '')
                .split(/\s+/)
                .filter(id => id && id !== targetId);
            if (shown) ids.push(targetId);
            if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
            else field.removeAttribute('aria-describedby');
        },

        fieldErrorMessage(field) {
            const labelledBy = document.getElementById(field.getAttribute('aria-labelledby'));
            const labelEl = labelledBy || field.labels?.[0];
            const label = (labelEl?.textContent || field.name || 'This field')
                .replace(/\(Required\)|\*/gi, '')
                .replace(/\s+/g, ' ')
                .trim();
            if (field.validity.valueMissing) {
                return field.type === 'file' ? `Upload ${label}.` : `${label} is required.`;
            }
            return field.validationMessage || `Check ${label}.`;
        },

        showPermitValidation(form) {
            if (!form) return;
            form.dataset.validationActive = 'true';
            const invalid = this.updatePermitValidation(form);
            if (invalid.length) {
                invalid[0].focus?.();
            }
        },

        updatePermitValidation(form) {
            if (!form || form.dataset.validationActive !== 'true') return [];
            const fields = Array.from(form.elements).filter(field => field.willValidate);
            const invalid = fields.filter(field => !field.validity.valid);

            for (const field of fields) {
                const container = field.closest('.ui-field') || field.parentElement;
                const errorId = this.fieldErrorId(field);
                let errorEl = container?.querySelector(`[data-client-field-error][id="${CSS.escape(errorId)}"]`);

                if (!field.validity.valid) {
                    field.setAttribute('aria-invalid', 'true');
                    if (container && !errorEl) {
                        errorEl = document.createElement('p');
                        errorEl.id = errorId;
                        errorEl.className = 'ui-field-error';
                        errorEl.setAttribute('role', 'alert');
                        errorEl.setAttribute('data-client-field-error', '');
                        container.appendChild(errorEl);
                    }
                    if (errorEl) {
                        const msg = this.fieldErrorMessage(field);
                        if (errorEl.textContent !== msg) errorEl.textContent = msg;
                        this.syncFieldErrorDescribedBy(field, errorId, true);
                    }
                } else {
                    field.setAttribute('aria-invalid', 'false');
                    errorEl?.remove();
                    this.syncFieldErrorDescribedBy(field, errorId, false);
                }
            }

            const existingToast = form.querySelector('[data-permit-validation]');
            if (invalid.length < 2) {
                existingToast?.remove();
                if (invalid.length === 0) delete form.dataset.validationActive;
                return invalid;
            }

            let toast = existingToast;
            if (!toast) {
                form.prepend(this.$refs.validationToast.content.cloneNode(true));
                toast = form.querySelector('[data-permit-validation]');
            }
            const message = `Fix ${invalid.length} fields before saving.`;
            const text = toast?.querySelector('[data-validation-message]');
            if (text && text.textContent !== message) text.textContent = message;
            return invalid;
        },

        get completedCount() {
            return this.steps.filter((s) => s.status === 'completed').length;
        },

        get completionPercent() {
            if (!this.steps.length) return 0;
            return Math.round((this.completedCount / this.steps.length) * 100);
        },

        getStepStatus(stepId) {
            const step = this.steps.find((s) => s.id === stepId);
            if (!step) return 'pending';
            if (step.optional) return 'optional';
            return step.status;
        },

        sectionPanelClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-selected': this.activeLifecycleStep === stepId,
                'is-completed-section': status === 'completed',
                'is-incomplete-section': status === 'incomplete',
            };
        },

        openUpload(type) {
            this.permitType = type;
            const dlg = document.getElementById('uploadSitePermitDialog');
            if (dlg && typeof dlg.showModal === 'function') {
                dlg.showModal();
            }
        },

        openConfirmAddress(actionUrl, label, printedAddr) {
            this.confirmAction = actionUrl;
            this.confirmTitle = label;
            this.confirmPrintedAddress = printedAddr;
            const dlg = document.getElementById('confirmAddressDialog');
            if (dlg && typeof dlg.showModal === 'function') {
                dlg.showModal();
            }
        },
    }));
}
