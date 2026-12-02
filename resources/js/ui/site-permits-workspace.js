export function registerSitePermitsWorkspace(Alpine) {
    Alpine.data('sitePermitsWorkspace', (config) => ({
        steps: config.steps || [],
        activeStepId: config.initialActiveId || (config.steps?.[0]?.id ?? 'business-permit'),
        openSections: config.initialOpenSection ? { [config.initialOpenSection]: true } : {},
        autoScrollLacking: Boolean(config.autoScrollLacking),
        isStepperStuck: false,
        isProgrammaticScroll: false,
        scrollTimer: null,

        savingDecision: false,
        decisionError: '',
        decisionErrorRow: '',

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
                for (const id of ['bp-checklist-status', 'bp-tab-progress']) {
                    document.getElementById(id).replaceWith(updated.getElementById(id));
                }
                this.steps = JSON.parse(updated.querySelector('[data-permit-steps]').dataset.permitSteps);

                const controls = document.getElementById('bp-record-controls');
                const ready = updated.getElementById(controls.id).dataset.ready;
                if (controls.dataset.ready !== ready) {
                    controls.dataset.ready = ready;
                    for (const id of ['bp-record-controls', 'bp-start-controls']) {
                        const current = document.getElementById(id);
                        if (ready === '1' && !current.firstElementChild) {
                            current.replaceChildren(...updated.getElementById(id).childNodes);
                        }
                        current.hidden = ready !== '1';
                    }
                    for (const button of document.querySelectorAll('[data-submission-gate]')) {
                        button.disabled = ready !== '1';
                        const selector = '[data-submission-warning="' + button.dataset.submissionGate + '"]';
                        document.querySelector(selector).replaceChildren(...updated.querySelector(selector).childNodes);
                    }
                }
                if (restoreFocus) {
                    this.$nextTick(() => row.querySelector('button[type="submit"]').focus({ preventScroll: true }));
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

        init() {
            this.$nextTick(() => {
                this.setupScrollTracking();
                if (this.autoScrollLacking && config.initialOpenSection) {
                    const sectionEl = document.getElementById(`section-${config.initialOpenSection}`);
                    const targetEl = sectionEl?.querySelector('[data-lacking-upload]') || sectionEl;
                    if (targetEl) {
                        const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        targetEl.scrollIntoView({
                            behavior: prefersReduced ? 'auto' : 'smooth',
                            block: 'center',
                        });
                    }
                }
            });
        },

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

        get activeStepLabel() {
            const match = this.steps.find((s) => s.id === this.activeStepId);
            return match ? match.label : (this.steps[0]?.label || '');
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
            if (step.status === 'completed') return 'completed';
            if (step.status === 'incomplete') return 'incomplete';
            return this.activeStepId === stepId ? 'active' : 'pending';
        },

        stepButtonClasses(stepId) {
            const status = this.getStepStatus(stepId);
            const isActive = this.activeStepId === stepId;

            return {
                'is-completed': status === 'completed',
                'is-incomplete': status === 'incomplete',
                'is-active': status === 'active',
                'is-pending': status === 'pending',
                'is-optional': status === 'optional',
                'is-current-ring': isActive && ['completed', 'incomplete', 'optional'].includes(status),
            };
        },

        stepConnectorClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-completed': status === 'completed',
                'is-active': status === 'active',
                'is-incomplete': status === 'incomplete',
            };
        },

        sectionPanelClasses(stepId) {
            const status = this.getStepStatus(stepId);
            return {
                'is-active-section': this.activeStepId === stepId,
                'is-completed-section': status === 'completed',
                'is-incomplete-section': status === 'incomplete',
            };
        },

        async navigateToStep(stepId, expand = true, documentId = null) {
            const step = this.steps.find((item) => item.id === stepId);
            if (!step) return;

            this.activeStepId = stepId;
            if (expand) {
                this.openSections[stepId] = true;
            }

            await this.$nextTick();
            const targetEl = document.getElementById(documentId || step.anchor);
            if (!targetEl) return;

            this.isProgrammaticScroll = true;
            clearTimeout(this.scrollTimer);

            const stepper = this.$refs.stickyStepperWrap;
            if (stepper) {
                const stepperHeight = stepper.getBoundingClientRect().height;
                const stickyTop = parseFloat(getComputedStyle(stepper).top) || 0;
                targetEl.style.scrollMarginTop = `${stepperHeight + stickyTop + 8}px`;
            }

            if (documentId) {
                targetEl.focus({ preventScroll: true });
            }

            const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            targetEl.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'start',
            });

            this.scrollTimer = setTimeout(() => {
                this.isProgrammaticScroll = false;
            }, 650);
        },

        setupScrollTracking() {
            const updateStickyState = () => {
                const wrap = this.$refs.stickyStepperWrap;
                if (wrap) {
                    this.isStepperStuck = wrap.getBoundingClientRect().top <= 14;
                }

                if (this.isProgrammaticScroll) return;

                const sections = Array.from(this.$root.querySelectorAll('[data-dd-section]'));
                if (!sections.length) return;

                const stepperHeight = wrap ? wrap.getBoundingClientRect().height : 92;
                const threshold = stepperHeight + 38;
                let currentId = sections[0].getAttribute('data-dd-section');

                for (const section of sections) {
                    if (section.getBoundingClientRect().top <= threshold) {
                        currentId = section.getAttribute('data-dd-section');
                    }
                }

                if (currentId && currentId !== this.activeStepId) {
                    this.activeStepId = currentId;
                }
            };

            window.addEventListener('scroll', updateStickyState, { passive: true });
            updateStickyState();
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
