export function registerSitePermitsWorkspace(Alpine) {
    Alpine.data('sitePermitsWorkspace', (config) => ({
        steps: config.steps || [],
        activeLifecycleStep: config.initialActiveStep || 'business-permit',
        objectUrls: new Map(),

        toast: {
            visible: false,
            title: '',
            message: '',
            tone: 'success',
        },
        toastTimer: null,
        savingPermitKey: '',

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

        async submitPermitForm(event, sectionId, permitKey) {
            const form = event.currentTarget;
            if (!form || this.savingPermitKey) return;
            if (!form.reportValidity()) return;

            const submitBtn = form.querySelector('button[type="submit"]');
            const originalLabel = submitBtn?.textContent?.trim() || '';
            this.savingPermitKey = permitKey || sectionId;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving…';
            }

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });

                const html = await response.text();
                const updated = new DOMParser().parseFromString(html, 'text/html');
                const nextSection = updated.getElementById('section-' + sectionId);

                if (!response.ok || !nextSection) {
                    this.showToast('Could not save permit', 'Please check your entries and try again.', 'warning');
                    return;
                }

                for (const id of ['section-' + sectionId, 'section-business-permit', 'bp-tab-progress', 'permits-lifecycle-rail']) {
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
                this.activeLifecycleStep = sectionId;

                const serverError = updated.querySelector('#section-' + sectionId + ' .ui-alert-error');
                const serverWarning = updated.querySelector('.pl-permit-page > .ui-alert-warning');
                const serverSuccess = updated.querySelector('.pl-permit-page > .ui-alert-success');

                if (serverError) {
                    this.showToast('Action required', 'Please fix the highlighted fields in this section.', 'warning');
                } else if (serverWarning) {
                    this.showToast('Saved with notice', serverWarning.textContent.trim(), 'warning');
                } else {
                    this.showToast('Saved', serverSuccess ? serverSuccess.textContent.trim() : 'Permit changes saved.', 'success');
                }
            } catch (error) {
                this.showToast('Save failed', error?.message || 'Could not save changes. Please try again.', 'warning');
            } finally {
                this.savingPermitKey = '';
                if (submitBtn && submitBtn.isConnected) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalLabel;
                }
            }
        },

        focusLifecycleStep(stepId, anchorId) {
            this.activeLifecycleStep = stepId;
            if (!anchorId) return;
            const target = document.getElementById(anchorId);
            if (!target) return;
            const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            target.scrollIntoView({
                behavior: prefersReduced ? 'auto' : 'smooth',
                block: 'start',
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

        async saveChecklistDecision(event, row) {
            if (this.savingDecision) return;

            const form = event.currentTarget;
            this.savingDecision = true;
            this.decisionErrorRow = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new FormData(form),
                });
                if (!response.ok) {
                    const result = await response.json().catch(() => ({}));
                    throw new Error(result.message || 'Could not save the change. Please try again.');
                }

                // The redirect contains the same server-evaluated state as a normal form submission.
                const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
                const nextRow = updated.getElementById(row.id);
                if (!nextRow) throw new Error('Unable to confirm the update. Check your session and try again.');

                const restoreFocus = row.contains(document.activeElement) || document.activeElement === document.body;
                row.replaceChildren(...nextRow.childNodes);
                const statusSelector = '[data-permit-item-status="' + CSS.escape(row.id.slice('prereq-'.length)) + '"]';
                const nextStatus = updated.querySelector(statusSelector);
                if (nextStatus) document.querySelector(statusSelector)?.replaceWith(nextStatus);
                for (const id of ['bp-checklist-status', 'bp-tab-progress', 'permits-lifecycle-rail']) {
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

                const controls = document.getElementById('bp-record-controls');
                const nextControls = controls ? updated.getElementById(controls.id) : null;
                const ready = nextControls?.dataset.ready;
                if (controls && ready !== undefined && controls.dataset.ready !== ready) {
                    controls.dataset.ready = ready;
                    for (const id of ['bp-record-controls', 'bp-start-controls']) {
                        const current = document.getElementById(id);
                        const nextNode = updated.getElementById(id);
                        if (!current || !nextNode) continue;
                        if (ready === '1' && !current.firstElementChild) {
                            current.replaceChildren(...nextNode.childNodes);
                        }
                        current.hidden = ready !== '1';
                    }
                    for (const button of document.querySelectorAll('[data-submission-gate]')) {
                        button.disabled = ready !== '1';
                        const selector = '[data-submission-warning="' + button.dataset.submissionGate + '"]';
                        const targetWarn = document.querySelector(selector);
                        const nextWarn = updated.querySelector(selector);
                        if (targetWarn && nextWarn) {
                            targetWarn.replaceChildren(...nextWarn.childNodes);
                        }
                    }
                }
                if (restoreFocus) {
                    this.$nextTick(() => row.querySelector('button[type="submit"]')?.focus({ preventScroll: true }));
                }
                this.showToast('Checklist updated', 'Business Permit requirements synced.', 'success');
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

        showPermitValidation(form) {
            if (!form) return;
            if (!form.querySelector('[data-permit-validation]')) {
                form.prepend(this.$refs.validationToast.content.cloneNode(true));
            }
            this.updatePermitValidation(form);
        },

        updatePermitValidation(form) {
            const toast = form?.querySelector('[data-permit-validation]');
            if (!toast) return;
            const invalid = Array.from(form.elements).filter(field => field.willValidate && !field.validity.valid);
            if (!invalid.length) {
                toast.remove();
                return;
            }
            const labels = invalid.map(field => {
                const labelledBy = document.getElementById(field.getAttribute('aria-labelledby'));
                const label = labelledBy || field.labels?.[0];
                return (label?.textContent || field.name).replace(/\(Required\)|\*/gi, '').replace(/\s+/g, ' ').trim();
            });
            const message = 'Complete or correct these fields: ' + labels.join(', ') + '.';
            const text = toast.querySelector('[data-validation-message]');
            if (text.textContent !== message) text.textContent = message;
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
