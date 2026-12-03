const STORAGE_KEY = 'gw_cms_sales_support_lto_application_draft_v1';

const SUPPORTING_DOC_KEYS = [
    'secretary_certificate',
    'corporate_secretary_ids',
    'authorized_signatory_ids',
    'business_permit_ctc',
    'business_permit_receipt',
    'invoice',
    'inspection_certificate',
];

const REQUIRED_PHOTO_KEYS = [
    'lto_tarpaulin',
    'glass_door',
    'facade',
];

function formatManilaTimestamp(date = new Date()) {
    try {
        return new Intl.DateTimeFormat('en-PH', {
            timeZone: 'Asia/Manila',
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        }).format(date);
    } catch {
        return date.toLocaleString();
    }
}

function emptySupportingDocs() {
    return Object.fromEntries(SUPPORTING_DOC_KEYS.map((key) => [key, '']));
}

function emptyFixedPhotos() {
    return Object.fromEntries(REQUIRED_PHOTO_KEYS.map((key) => [key, '']));
}

function defaultShowroomAngles() {
    return [
        { id: 'angle-1', label: 'Showroom Angle 1', file: '' },
        { id: 'angle-2', label: 'Showroom Angle 2', file: '' },
    ];
}

export function registerSalesSupportLtoApplication(Alpine) {
    Alpine.data('salesSupportLtoApplication', (config = {}) => ({
        autoDate: config.autoDate || new Date().toISOString().slice(0, 10),
        dealership: config.dealership || {},
        activeLifecycleStep: 'lto-checklist',
        objectUrls: new Map(),
        nextAngleSeq: 3,

        // Floating toast (exact GW-CMS dd-toast-stack behavior)
        toast: {
            visible: false,
            title: '',
            message: '',
            tone: 'success',
        },
        toastTimer: null,

        // Panel 1: Checklist / Submission state
        applicationSubmitted: false,
        submittedAt: '',

        // Panel 2A: Create MAIRDOE Account
        mairdoe: {
            accountNumber: '',
            dateCreated: '',
            proofFile: '',
            saved: false,
            editing: true,
            savedAt: '',
        },
        mairdoeSnapshot: null,

        // Panel 2B: Application Form
        appForm: {
            date: config.autoDate || new Date().toISOString().slice(0, 10),
            businessName: '',
            businessAddress: '',
            contactNumber: '',
            emailAddress: '',
            authorizedRepresentative: '',
            designation: '',
            signedFormFile: '',
            saved: false,
            editing: true,
            savedAt: '',
        },
        appFormSnapshot: null,

        // Panel 3: Supporting Documents
        docs: emptySupportingDocs(),
        docsSnapshot: emptySupportingDocs(),
        docsSaved: false,
        docsEditing: true,
        docsSavedAt: '',

        // Panel 4: Photos
        showroomAngles: defaultShowroomAngles(),
        showroomAnglesSnapshot: defaultShowroomAngles(),
        fixedPhotos: emptyFixedPhotos(),
        fixedPhotosSnapshot: emptyFixedPhotos(),
        photosSaved: false,
        photosEditing: true,
        photosSavedAt: '',

        init() {
            this.appForm.date = this.autoDate;
            this.mairdoeSnapshot = this.cloneMairdoe();
            this.appFormSnapshot = this.cloneAppForm();
            this.docsSnapshot = { ...this.docs };
            this.showroomAnglesSnapshot = this.cloneAngles(this.showroomAngles);
            this.fixedPhotosSnapshot = { ...this.fixedPhotos };
            this.restoreDraft();
        },

        cloneMairdoe() {
            return {
                accountNumber: this.mairdoe.accountNumber,
                dateCreated: this.mairdoe.dateCreated,
                proofFile: this.mairdoe.proofFile,
            };
        },

        cloneAppForm() {
            return {
                date: this.autoDate,
                businessName: this.appForm.businessName,
                businessAddress: this.appForm.businessAddress,
                contactNumber: this.appForm.contactNumber,
                emailAddress: this.appForm.emailAddress,
                authorizedRepresentative: this.appForm.authorizedRepresentative,
                designation: this.appForm.designation,
                signedFormFile: this.appForm.signedFormFile,
            };
        },

        cloneAngles(angles) {
            return angles.map((angle) => ({ ...angle }));
        },

        persistDraft() {
            try {
                const payload = {
                    applicationSubmitted: this.applicationSubmitted,
                    submittedAt: this.submittedAt,
                    mairdoe: { ...this.mairdoe },
                    appForm: { ...this.appForm, date: this.autoDate },
                    docs: { ...this.docs },
                    docsSaved: this.docsSaved,
                    docsEditing: this.docsEditing,
                    docsSavedAt: this.docsSavedAt,
                    showroomAngles: this.cloneAngles(this.showroomAngles),
                    fixedPhotos: { ...this.fixedPhotos },
                    photosSaved: this.photosSaved,
                    photosEditing: this.photosEditing,
                    photosSavedAt: this.photosSavedAt,
                    nextAngleSeq: this.nextAngleSeq,
                };
                window.localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
            } catch {
                // Ignore storage quota or private-mode errors in prototype preview.
            }
        },

        restoreDraft() {
            try {
                const raw = window.localStorage.getItem(STORAGE_KEY);
                if (!raw) return;
                const saved = JSON.parse(raw);
                if (!saved || typeof saved !== 'object') return;

                if (saved.mairdoe) {
                    this.mairdoe = { ...this.mairdoe, ...saved.mairdoe };
                    this.mairdoeSnapshot = this.cloneMairdoe();
                }
                if (saved.appForm) {
                    this.appForm = { ...this.appForm, ...saved.appForm, date: this.autoDate };
                    this.appFormSnapshot = this.cloneAppForm();
                }
                if (saved.docs) {
                    this.docs = { ...emptySupportingDocs(), ...saved.docs };
                    this.docsSnapshot = { ...this.docs };
                    this.docsSaved = Boolean(saved.docsSaved);
                    this.docsEditing = saved.docsEditing !== undefined ? Boolean(saved.docsEditing) : !this.docsSaved;
                    this.docsSavedAt = saved.docsSavedAt || '';
                }
                if (Array.isArray(saved.showroomAngles) && saved.showroomAngles.length >= 2) {
                    this.showroomAngles = this.cloneAngles(saved.showroomAngles);
                    this.showroomAnglesSnapshot = this.cloneAngles(this.showroomAngles);
                }
                if (saved.fixedPhotos) {
                    this.fixedPhotos = { ...emptyFixedPhotos(), ...saved.fixedPhotos };
                    this.fixedPhotosSnapshot = { ...this.fixedPhotos };
                }
                if (saved.photosSaved !== undefined) {
                    this.photosSaved = Boolean(saved.photosSaved);
                    this.photosEditing = saved.photosEditing !== undefined ? Boolean(saved.photosEditing) : !this.photosSaved;
                    this.photosSavedAt = saved.photosSavedAt || '';
                }
                if (typeof saved.nextAngleSeq === 'number' && saved.nextAngleSeq >= 3) {
                    this.nextAngleSeq = saved.nextAngleSeq;
                }
                this.applicationSubmitted = Boolean(saved.applicationSubmitted);
                this.submittedAt = saved.submittedAt || '';
            } catch {
                // Ignore malformed local draft data.
            }
        },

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

        // Inline form validation toast (matches permits-sections-tab.blade.php)
        showFormValidation(form) {
            if (!form || !this.$refs.validationToast) return;
            if (!form.querySelector('[data-permit-validation]')) {
                form.prepend(this.$refs.validationToast.content.cloneNode(true));
            }
            this.updateFormValidation(form);
        },

        updateFormValidation(form) {
            const toast = form?.querySelector('[data-permit-validation]');
            if (!toast) return;
            const invalid = Array.from(form.elements).filter((field) => field.willValidate && !field.validity.valid);
            if (!invalid.length) {
                toast.remove();
                return;
            }
            const labels = invalid.map((field) => {
                const labelledBy = field.getAttribute('aria-labelledby')
                    ? document.getElementById(field.getAttribute('aria-labelledby'))
                    : null;
                const label = labelledBy || field.labels?.[0];
                return (label?.textContent || field.name).replace(/\(Required\)|\*/gi, '').replace(/\s+/g, ' ').trim();
            });
            const message = 'Complete or correct these fields: ' + labels.join(', ') + '.';
            const text = toast.querySelector('[data-validation-message]');
            if (text && text.textContent !== message) {
                text.textContent = message;
            }
        },

        clearFormValidation(form) {
            form?.querySelector('[data-permit-validation]')?.remove();
        },

        // File preview & local blob management (reuses companyDocumentPreview modal)
        registerLocalFile(inputId, file) {
            if (!inputId || !file) return;
            const previousUrl = this.objectUrls.get(inputId);
            if (previousUrl) {
                URL.revokeObjectURL(previousUrl);
            }
            this.objectUrls.set(inputId, URL.createObjectURL(file));
        },

        clearLocalPreview(inputId) {
            const previousUrl = this.objectUrls.get(inputId);
            if (previousUrl) {
                URL.revokeObjectURL(previousUrl);
                this.objectUrls.delete(inputId);
            }
        },

        getLocalPreviewUrl(inputId) {
            return this.objectUrls.get(inputId) || '';
        },

        previewLocalFile(inputId, title, fileName) {
            const blobUrl = this.objectUrls.get(inputId);
            if (blobUrl) {
                window.dispatchEvent(new CustomEvent('company-document-preview', {
                    detail: {
                        title: `${title} — ${this.dealership.operating_name || 'LTO Application'}`,
                        file_name: fileName || title,
                        preview_url: blobUrl,
                        download_url: blobUrl,
                    },
                }));
                return;
            }
            this.showToast(
                'Preview unavailable after reload',
                'Re-select the local file in Edit mode to preview it in this browser session.',
                'info',
            );
        },

        // Navigation & Focus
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

        jumpToItem(stepId, anchorId) {
            this.focusLifecycleStep(stepId, anchorId);
            this.$nextTick(() => {
                const target = document.getElementById(anchorId);
                const focusable = target?.querySelector('input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), button:not([disabled])');
                if (focusable) {
                    focusable.focus({ preventScroll: true });
                }
            });
        },

        // Panel 2A Actions: Create MAIRDOE Account
        saveMairdoe(event) {
            const form = event.currentTarget;
            if (!form.reportValidity()) {
                this.showFormValidation(form);
                this.showToast('Action required', 'Please enter the required MAIRDOE account number.', 'warning');
                return;
            }

            this.clearFormValidation(form);
            this.mairdoe.accountNumber = this.mairdoe.accountNumber.trim();
            this.mairdoe.saved = true;
            this.mairdoe.editing = false;
            this.mairdoe.savedAt = formatManilaTimestamp();
            this.mairdoeSnapshot = this.cloneMairdoe();
            this.activeLifecycleStep = 'application-details';
            this.persistDraft();

            this.showToast(
                'MAIRDOE account saved',
                `Account ${this.mairdoe.accountNumber} recorded and synced to the LTO checklist.`,
                'success',
            );
        },

        editMairdoe() {
            this.mairdoeSnapshot = this.cloneMairdoe();
            this.mairdoe.editing = true;
            this.activeLifecycleStep = 'application-details';
        },

        cancelMairdoe(form) {
            if (this.mairdoeSnapshot) {
                this.mairdoe.accountNumber = this.mairdoeSnapshot.accountNumber;
                this.mairdoe.dateCreated = this.mairdoeSnapshot.dateCreated;
                this.mairdoe.proofFile = this.mairdoeSnapshot.proofFile;
            }
            const fileEl = document.getElementById('lto-mairdoe-proof');
            if (fileEl) fileEl.value = '';
            this.clearFormValidation(form);
            this.mairdoe.editing = false;
            this.showToast('Changes discarded', 'Restored saved MAIRDOE account details.', 'info');
        },

        // Panel 2B Actions: Application Form
        saveAppForm(event) {
            const form = event.currentTarget;
            if (!form.reportValidity()) {
                this.showFormValidation(form);
                this.showToast('Action required', 'Complete all required Application Form fields before saving.', 'warning');
                return;
            }

            this.clearFormValidation(form);
            this.appForm.date = this.autoDate;
            this.appForm.businessName = this.appForm.businessName.trim();
            this.appForm.businessAddress = this.appForm.businessAddress.trim();
            this.appForm.contactNumber = this.appForm.contactNumber.trim();
            this.appForm.emailAddress = this.appForm.emailAddress.trim();
            this.appForm.authorizedRepresentative = this.appForm.authorizedRepresentative.trim();
            this.appForm.designation = this.appForm.designation.trim();
            this.appForm.saved = true;
            this.appForm.editing = false;
            this.appForm.savedAt = formatManilaTimestamp();
            this.appFormSnapshot = this.cloneAppForm();
            this.activeLifecycleStep = 'application-details';
            this.persistDraft();

            if (this.appForm.signedFormFile) {
                this.showToast(
                    'Application Form completed',
                    'Application details and signed notarized form saved.',
                    'success',
                );
            } else {
                this.showToast(
                    'Application details saved',
                    'Upload the signed and notarized application form to complete this checklist item.',
                    'info',
                );
            }
        },

        editAppForm() {
            this.appFormSnapshot = this.cloneAppForm();
            this.appForm.editing = true;
            this.activeLifecycleStep = 'application-details';
        },

        cancelAppForm(form) {
            if (this.appFormSnapshot) {
                this.appForm.date = this.autoDate;
                this.appForm.businessName = this.appFormSnapshot.businessName;
                this.appForm.businessAddress = this.appFormSnapshot.businessAddress;
                this.appForm.contactNumber = this.appFormSnapshot.contactNumber;
                this.appForm.emailAddress = this.appFormSnapshot.emailAddress;
                this.appForm.authorizedRepresentative = this.appFormSnapshot.authorizedRepresentative;
                this.appForm.designation = this.appFormSnapshot.designation;
                this.appForm.signedFormFile = this.appFormSnapshot.signedFormFile;
            }
            const fileEl = document.getElementById('lto-application-form-file');
            if (fileEl) fileEl.value = '';
            this.clearFormValidation(form);
            this.appForm.editing = false;
            this.showToast('Changes discarded', 'Restored saved Application Form details.', 'info');
        },

        exportFormPreview() {
            if (!this.appForm.businessName || !this.appForm.authorizedRepresentative) {
                this.showToast(
                    'Fill out form details first',
                    'Enter the required application fields before exporting the printable LTO form.',
                    'warning',
                );
                return;
            }
            this.showToast(
                'Printable LTO Form preview',
                'Backend PDF template export will populate LTO NEW APPLICATION FORM (blank).pdf.',
                'info',
            );
        },

        // Panel 3 Actions: Supporting Documents
        saveSupportingDocs() {
            const uploadedCount = this.supportingUploadedCount;
            if (uploadedCount === 0) {
                this.showToast(
                    'No files selected',
                    'Upload at least one supporting document before saving.',
                    'warning',
                );
                return;
            }

            this.docsSnapshot = { ...this.docs };
            this.docsSaved = true;
            this.docsEditing = false;
            this.docsSavedAt = formatManilaTimestamp();
            this.activeLifecycleStep = 'supporting-documents';
            this.persistDraft();

            if (uploadedCount === SUPPORTING_DOC_KEYS.length) {
                this.showToast(
                    'All supporting documents saved',
                    `${uploadedCount} of ${SUPPORTING_DOC_KEYS.length} required documents are on file.`,
                    'success',
                );
            } else {
                this.showToast(
                    'Supporting documents saved',
                    `${uploadedCount} of ${SUPPORTING_DOC_KEYS.length} supporting documents saved. You can upload the rest anytime.`,
                    'success',
                );
            }
        },

        editSupportingDocs() {
            this.docsSnapshot = { ...this.docs };
            this.docsEditing = true;
            this.activeLifecycleStep = 'supporting-documents';
        },

        cancelSupportingDocs() {
            this.docs = { ...this.docsSnapshot };
            for (const key of SUPPORTING_DOC_KEYS) {
                const el = document.getElementById('lto-doc-input-' + key);
                if (el) el.value = '';
            }
            this.docsEditing = false;
            this.showToast('Changes discarded', 'Restored saved supporting documents.', 'info');
        },

        // Panel 4 Actions: Photos
        addShowroomAngle() {
            if (this.showroomAngles.length >= 6) {
                this.showToast('Angle limit reached', 'Up to 6 showroom angle slots can be added.', 'info');
                return;
            }
            const num = this.nextAngleSeq++;
            this.showroomAngles.push({
                id: 'angle-' + num,
                label: `Showroom Angle ${num}`,
                file: '',
            });
        },

        removeShowroomAngle(index) {
            if (this.showroomAngles.length <= 2) return;
            const removed = this.showroomAngles[index];
            if (removed) {
                this.clearLocalPreview('lto-photo-' + removed.id);
            }
            this.showroomAngles.splice(index, 1);
        },

        savePhotos() {
            const totalAttached = this.showroomUploadedCount + this.fixedPhotosUploadedCount;
            if (totalAttached === 0) {
                this.showToast(
                    'No photos selected',
                    'Upload at least one showroom or signage photo before saving.',
                    'warning',
                );
                return;
            }

            this.showroomAnglesSnapshot = this.cloneAngles(this.showroomAngles);
            this.fixedPhotosSnapshot = { ...this.fixedPhotos };
            this.photosSaved = true;
            this.photosEditing = false;
            this.photosSavedAt = formatManilaTimestamp();
            this.activeLifecycleStep = 'photos';
            this.persistDraft();

            if (this.photosStepStatus === 'completed') {
                this.showToast(
                    'All required photos saved',
                    'Showroom display angles, LTO tarpaulin, glass door, and facade photos are complete.',
                    'success',
                );
            } else {
                this.showToast(
                    'Photos saved',
                    `${this.photoCategoriesCompletedCount} of 4 photo requirements completed.`,
                    'success',
                );
            }
        },

        editPhotos() {
            this.showroomAnglesSnapshot = this.cloneAngles(this.showroomAngles);
            this.fixedPhotosSnapshot = { ...this.fixedPhotos };
            this.photosEditing = true;
            this.activeLifecycleStep = 'photos';
        },

        cancelPhotos() {
            this.showroomAngles = this.cloneAngles(this.showroomAnglesSnapshot);
            this.fixedPhotos = { ...this.fixedPhotosSnapshot };
            for (const angle of this.showroomAngles) {
                const el = document.getElementById('lto-photo-' + angle.id);
                if (el) el.value = '';
            }
            for (const key of REQUIRED_PHOTO_KEYS) {
                const el = document.getElementById('lto-photo-input-' + key);
                if (el) el.value = '';
            }
            this.photosEditing = false;
            this.showToast('Changes discarded', 'Restored saved site and showroom photos.', 'info');
        },

        // Panel 1 Action: Submit LTO Application
        submitApplication() {
            if (!this.readyToSubmit) {
                this.showToast(
                    'Checklist incomplete',
                    `Complete all ${this.checklistTotalCount} checklist items before submitting the LTO application.`,
                    'warning',
                );
                return;
            }
            this.applicationSubmitted = true;
            this.submittedAt = formatManilaTimestamp();
            this.activeLifecycleStep = 'lto-checklist';
            this.persistDraft();
            this.showToast(
                'LTO Application ready & submitted',
                'All checklist items, documents, and showroom photos are complete.',
                'success',
            );
        },

        resetPrototypeDemo() {
            try {
                window.localStorage.removeItem(STORAGE_KEY);
            } catch {
                // ignore
            }
            for (const url of this.objectUrls.values()) {
                URL.revokeObjectURL(url);
            }
            this.objectUrls.clear();
            this.applicationSubmitted = false;
            this.submittedAt = '';
            this.mairdoe = { accountNumber: '', dateCreated: '', proofFile: '', saved: false, editing: true, savedAt: '' };
            this.mairdoeSnapshot = this.cloneMairdoe();
            this.appForm = {
                date: this.autoDate,
                businessName: '',
                businessAddress: '',
                contactNumber: '',
                emailAddress: '',
                authorizedRepresentative: '',
                designation: '',
                signedFormFile: '',
                saved: false,
                editing: true,
                savedAt: '',
            };
            this.appFormSnapshot = this.cloneAppForm();
            this.docs = emptySupportingDocs();
            this.docsSnapshot = emptySupportingDocs();
            this.docsSaved = false;
            this.docsEditing = true;
            this.docsSavedAt = '';
            this.showroomAngles = defaultShowroomAngles();
            this.showroomAnglesSnapshot = defaultShowroomAngles();
            this.fixedPhotos = emptyFixedPhotos();
            this.fixedPhotosSnapshot = emptyFixedPhotos();
            this.photosSaved = false;
            this.photosEditing = true;
            this.photosSavedAt = '';
            this.nextAngleSeq = 3;
            this.activeLifecycleStep = 'lto-checklist';
            this.showToast('Workspace reset', 'Cleared local prototype entries.', 'info');
        },

        // Computed status getters
        get mairdoeComplete() {
            return this.mairdoe.saved && this.mairdoe.accountNumber.trim() !== '';
        },

        get appFormDetailsComplete() {
            return this.appForm.saved
                && this.appForm.date.trim() !== ''
                && this.appForm.businessName.trim() !== ''
                && this.appForm.businessAddress.trim() !== ''
                && this.appForm.contactNumber.trim() !== ''
                && this.appForm.emailAddress.trim() !== ''
                && this.appForm.authorizedRepresentative.trim() !== ''
                && this.appForm.designation.trim() !== '';
        },

        get appFormComplete() {
            return this.appFormDetailsComplete && this.appForm.signedFormFile !== '';
        },

        get supportingUploadedCount() {
            return SUPPORTING_DOC_KEYS.filter((key) => Boolean(this.docs[key])).length;
        },

        get supportingSavedCount() {
            if (!this.docsSaved) return 0;
            return SUPPORTING_DOC_KEYS.filter((key) => Boolean(this.docsSnapshot[key])).length;
        },

        isDocComplete(key) {
            return this.docsSaved && Boolean(this.docsSnapshot[key]);
        },

        get showroomUploadedCount() {
            return this.showroomAngles.filter((angle) => Boolean(angle.file)).length;
        },

        get showroomSavedCount() {
            if (!this.photosSaved) return 0;
            return this.showroomAnglesSnapshot.filter((angle) => Boolean(angle.file)).length;
        },

        get showroomSectionComplete() {
            return this.showroomSavedCount >= 2;
        },

        get fixedPhotosUploadedCount() {
            return REQUIRED_PHOTO_KEYS.filter((key) => Boolean(this.fixedPhotos[key])).length;
        },

        get fixedPhotosSavedCount() {
            if (!this.photosSaved) return 0;
            return REQUIRED_PHOTO_KEYS.filter((key) => Boolean(this.fixedPhotosSnapshot[key])).length;
        },

        isFixedPhotoComplete(key) {
            return this.photosSaved && Boolean(this.fixedPhotosSnapshot[key]);
        },

        get photoCategoriesCompletedCount() {
            let count = this.showroomSectionComplete ? 1 : 0;
            for (const key of REQUIRED_PHOTO_KEYS) {
                if (this.isFixedPhotoComplete(key)) count++;
            }
            return count;
        },

        // Checklist items (13 total, synced live across all 4 panels)
        get checklistLeftItems() {
            return [
                {
                    key: 'mairdoe',
                    label: 'MAIRDOE account number',
                    done: this.mairdoeComplete,
                    inProgress: false,
                    step: 'application-details',
                    anchor: 'lto-item-mairdoe',
                },
                {
                    key: 'application_form',
                    label: 'Application Form',
                    done: this.appFormComplete,
                    inProgress: this.appFormDetailsComplete && !this.appFormComplete,
                    step: 'application-details',
                    anchor: 'lto-item-application-form',
                },
                {
                    key: 'secretary_certificate',
                    label: "Secretary's Certificate",
                    done: this.isDocComplete('secretary_certificate'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-secretary_certificate',
                },
                {
                    key: 'corporate_secretary_ids',
                    label: 'Corporate Secretary IDs',
                    done: this.isDocComplete('corporate_secretary_ids'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-corporate_secretary_ids',
                },
                {
                    key: 'authorized_signatory_ids',
                    label: 'Authorized Signatory IDs',
                    done: this.isDocComplete('authorized_signatory_ids'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-authorized_signatory_ids',
                },
                {
                    key: 'business_permit_ctc',
                    label: 'Business Permit CTC',
                    done: this.isDocComplete('business_permit_ctc'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-business_permit_ctc',
                },
                {
                    key: 'business_permit_receipt',
                    label: 'Business Permit Receipt',
                    done: this.isDocComplete('business_permit_receipt'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-business_permit_receipt',
                },
                {
                    key: 'invoice',
                    label: 'Invoice',
                    done: this.isDocComplete('invoice'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-invoice',
                },
                {
                    key: 'inspection_certificate',
                    label: 'Inspection Certificate',
                    done: this.isDocComplete('inspection_certificate'),
                    inProgress: false,
                    step: 'supporting-documents',
                    anchor: 'lto-doc-inspection_certificate',
                },
            ];
        },

        get checklistRightItems() {
            return [
                {
                    key: 'showroom_angles',
                    label: 'Showroom Display Angles',
                    done: this.showroomSectionComplete,
                    inProgress: this.showroomSavedCount === 1,
                    step: 'photos',
                    anchor: 'lto-photo-showroom',
                },
                {
                    key: 'lto_tarpaulin',
                    label: 'LTO Process Flow Tarpaulin',
                    done: this.isFixedPhotoComplete('lto_tarpaulin'),
                    inProgress: false,
                    step: 'photos',
                    anchor: 'lto-photo-lto_tarpaulin',
                },
                {
                    key: 'glass_door',
                    label: 'Glass Door Signage',
                    done: this.isFixedPhotoComplete('glass_door'),
                    inProgress: false,
                    step: 'photos',
                    anchor: 'lto-photo-glass_door',
                },
                {
                    key: 'facade',
                    label: 'Front Showroom Facade',
                    done: this.isFixedPhotoComplete('facade'),
                    inProgress: false,
                    step: 'photos',
                    anchor: 'lto-photo-facade',
                },
            ];
        },

        get checklistAllItems() {
            return [...this.checklistLeftItems, ...this.checklistRightItems];
        },

        get checklistTotalCount() {
            return this.checklistAllItems.length;
        },

        get checklistCompletedCount() {
            return this.checklistAllItems.filter((item) => item.done).length;
        },

        get readyToSubmit() {
            return this.checklistCompletedCount === this.checklistTotalCount;
        },

        // 4 Panel / Lifecycle Step Statuses
        get checklistStepStatus() {
            if (this.applicationSubmitted || this.readyToSubmit) return 'completed';
            if (this.checklistCompletedCount > 0 || this.appFormDetailsComplete || this.showroomSavedCount > 0) return 'incomplete';
            return 'pending';
        },

        get applicationDetailsStepStatus() {
            if (this.mairdoeComplete && this.appFormComplete) return 'completed';
            if (this.mairdoeComplete || this.appFormDetailsComplete || this.appForm.saved) return 'incomplete';
            return 'pending';
        },

        get supportingDocsStepStatus() {
            if (this.supportingSavedCount === SUPPORTING_DOC_KEYS.length) return 'completed';
            if (this.supportingSavedCount > 0) return 'incomplete';
            return 'pending';
        },

        get photosStepStatus() {
            if (this.photoCategoriesCompletedCount === 4) return 'completed';
            if (this.photoCategoriesCompletedCount > 0 || this.showroomSavedCount > 0) return 'incomplete';
            return 'pending';
        },

        get lifecycleSteps() {
            return [
                {
                    id: 'lto-checklist',
                    stepNumber: 1,
                    title: 'Checklist',
                    anchor: 'section-lto-checklist',
                    status: this.checklistStepStatus,
                    progressSummary: `${this.checklistCompletedCount}/${this.checklistTotalCount} ready`,
                    completedAt: this.submittedAt || '',
                    summaryRows: [
                        {
                            label: 'Items',
                            value: `${this.checklistCompletedCount}/${this.checklistTotalCount}`,
                            tone: this.readyToSubmit ? 'done' : 'warn',
                        },
                        {
                            label: 'Status',
                            value: this.applicationSubmitted
                                ? 'Submitted'
                                : (this.readyToSubmit ? 'Ready' : 'In Progress'),
                            tone: this.applicationSubmitted || this.readyToSubmit ? 'done' : 'muted',
                        },
                    ],
                },
                {
                    id: 'application-details',
                    stepNumber: 2,
                    title: 'Application Details',
                    anchor: 'section-application-details',
                    status: this.applicationDetailsStepStatus,
                    progressSummary: 'MAIRDOE & Application Form',
                    completedAt: this.applicationDetailsStepStatus === 'completed'
                        ? (this.appForm.savedAt || this.mairdoe.savedAt)
                        : '',
                    summaryRows: [
                        {
                            label: 'MAIRDOE',
                            value: this.mairdoeComplete ? this.mairdoe.accountNumber : 'Pending',
                            tone: this.mairdoeComplete ? 'done' : 'muted',
                        },
                        {
                            label: 'Form',
                            value: this.appFormComplete
                                ? 'Uploaded'
                                : (this.appFormDetailsComplete ? 'Needs upload' : 'Pending'),
                            tone: this.appFormComplete ? 'done' : (this.appFormDetailsComplete ? 'warn' : 'muted'),
                        },
                    ],
                },
                {
                    id: 'supporting-documents',
                    stepNumber: 3,
                    title: 'Supporting Documents',
                    anchor: 'section-supporting-documents',
                    status: this.supportingDocsStepStatus,
                    progressSummary: `${this.supportingSavedCount}/${SUPPORTING_DOC_KEYS.length} uploaded`,
                    completedAt: this.supportingDocsStepStatus === 'completed' ? this.docsSavedAt : '',
                    summaryRows: [
                        {
                            label: 'Uploaded',
                            value: `${this.supportingSavedCount}/${SUPPORTING_DOC_KEYS.length}`,
                            tone: this.supportingSavedCount === SUPPORTING_DOC_KEYS.length ? 'done' : 'warn',
                        },
                    ],
                },
                {
                    id: 'photos',
                    stepNumber: 4,
                    title: 'Photos',
                    anchor: 'section-photos',
                    status: this.photosStepStatus,
                    progressSummary: `${this.photoCategoriesCompletedCount}/4 complete`,
                    completedAt: this.photosStepStatus === 'completed' ? this.photosSavedAt : '',
                    summaryRows: [
                        {
                            label: 'Showroom',
                            value: `${this.showroomSavedCount} angle(s)`,
                            tone: this.showroomSectionComplete ? 'done' : (this.showroomSavedCount > 0 ? 'warn' : 'muted'),
                        },
                        {
                            label: 'Signage & Facade',
                            value: `${this.fixedPhotosSavedCount}/3`,
                            tone: this.fixedPhotosSavedCount === 3 ? 'done' : (this.fixedPhotosSavedCount > 0 ? 'warn' : 'muted'),
                        },
                    ],
                },
            ];
        },

        get completedStepsCount() {
            return this.lifecycleSteps.filter((step) => step.status === 'completed').length;
        },

        get completionPercent() {
            return Math.round((this.completedStepsCount / this.lifecycleSteps.length) * 100);
        },

        get overallStatus() {
            if (this.completedStepsCount === this.lifecycleSteps.length) {
                return { badgeClass: 'ui-badge-resolved', label: 'COMPLETED' };
            }
            if (this.completedStepsCount > 0 || this.lifecycleSteps.some((step) => step.status === 'incomplete')) {
                return { badgeClass: 'ui-badge-info', label: 'IN PROGRESS' };
            }
            return { badgeClass: 'ui-badge-cancelled', label: 'PENDING' };
        },

        sectionPanelClasses(stepId) {
            const step = this.lifecycleSteps.find((s) => s.id === stepId);
            const status = step?.status || 'pending';
            return {
                'is-completed-section': status === 'completed',
                'is-incomplete-section': status === 'incomplete',
            };
        },

        stepBadgeClass(status) {
            if (status === 'completed') return 'ui-badge-resolved';
            if (status === 'incomplete') return 'ui-badge-in-progress';
            return 'ui-badge-cancelled';
        },

        stepBadgeLabel(status) {
            if (status === 'completed') return 'COMPLETED';
            if (status === 'incomplete') return 'IN PROGRESS';
            return 'PENDING';
        },
    }));
}
