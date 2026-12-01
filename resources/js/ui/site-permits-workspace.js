export function registerSitePermitsWorkspace(Alpine) {
    Alpine.data('sitePermitsWorkspace', (config) => ({
        steps: config.steps || [],
        activeStepId: config.initialActiveId || (config.steps?.[0]?.id ?? 'prerequisites'),
        openSections: config.initialOpenSection ? { [config.initialOpenSection]: true } : {},
        lackingItemsBySection: config.lackingItemsBySection || {},
        autoScrollLacking: Boolean(config.autoScrollLacking),
        pulsingUploads: {},
        pulseTimers: {},
        prevOpenSections: config.initialOpenSection ? { [config.initialOpenSection]: true } : {},
        isStepperStuck: false,
        isProgrammaticScroll: false,
        scrollTimer: null,

        // Baseline upload modal state (existing operating site / admin)
        permitType: config.defaultPermitType || 'lease_contract',

        // Same-site address confirmation modal state
        confirmAction: '',
        confirmTitle: '',
        confirmPrintedAddress: '',

        init() {
            if (config.initialOpenSection) {
                this.pulseLackingForSection(config.initialOpenSection);
            }

            this.$watch('openSections', (current) => {
                for (const [sectionId, isOpen] of Object.entries(current || {})) {
                    if (isOpen && !this.prevOpenSections[sectionId]) {
                        this.pulseLackingForSection(sectionId);
                    }
                }
                this.prevOpenSections = { ...(current || {}) };
            });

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

        pulseLackingForSection(sectionId) {
            const keys = this.lackingItemsBySection[sectionId] || [];
            if (!keys.length) return;

            for (const key of keys) {
                if (this.pulseTimers[key]) {
                    clearTimeout(this.pulseTimers[key]);
                }
                this.pulsingUploads = { ...this.pulsingUploads, [key]: true };
                this.pulseTimers[key] = setTimeout(() => {
                    const next = { ...this.pulsingUploads };
                    delete next[key];
                    this.pulsingUploads = next;
                    delete this.pulseTimers[key];
                }, 3000);
            }
        },

        isUploadPulsing(permitKey) {
            return Boolean(this.pulsingUploads[permitKey]);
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
                'is-current-ring': isActive && (status === 'completed' || status === 'incomplete'),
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

        navigateToStep(stepId, expand = true) {
            const step = this.steps.find((item) => item.id === stepId);
            if (!step) return;

            this.activeStepId = stepId;
            if (expand) {
                this.openSections[stepId] = true;
            }

            const targetEl = document.getElementById(step.anchor);
            if (!targetEl) return;

            this.isProgrammaticScroll = true;
            clearTimeout(this.scrollTimer);

            const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            targetEl.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'start',
            });

            const trigger = this.$root.querySelector(`[data-step-trigger="${stepId}"]`);
            if (trigger && typeof trigger.scrollIntoView === 'function') {
                trigger.scrollIntoView({
                    behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    inline: 'nearest',
                    block: 'nearest',
                });
            }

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
