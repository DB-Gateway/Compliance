import './ui/desktop-notifications';
import { initUiDialogs } from './ui/dialog';
import { initUiPrimitives } from './ui/primitives';
import { directoryRange, initPageFilters } from './ui/page-filters';
import { initClickableRows } from './ui/clickable-rows';
import { initDocumentRequestPreviews } from './ui/document-request-previews';
import { initDocumentReads } from './ui/document-reads';
import { initDndReads } from './ui/dnd-reads';
import { initAuditLogs } from './ui/audit-logs';
import { initUsersAndRoles } from './ui/users-and-roles';
import { registerNotificationToast } from './ui/notification-toast';
import { initWorkspaceResize } from './ui/workspace-resize';
import { prefetchOnIntent } from './ui/frontend-performance';
import { initWorkspaceFeedback } from './ui/workspace-feedback';

import Alpine from 'alpinejs';

window.Alpine = Alpine;
initWorkspaceFeedback();
registerNotificationToast(Alpine);

const dealerEntry = () => import('./ui/dealer-development-entry');

async function start() {
    const components = new Set([...document.querySelectorAll('[x-data]')]
        .map(node => node.getAttribute('x-data').trim().match(/^\w+/)?.[0]));
    const uses = (...names) => names.some(name => components.has(name));
    await Promise.all([
        uses('dealerReport')
            && import('./ui/dealer-report').then(module => module.registerDealerReport(Alpine)),
        uses('dealerDevelopmentCompleted')
            && import('./ui/dealer-development-completed').then(module => module.registerDealerDevelopmentCompleted(Alpine)),
        uses('dealerDevelopmentEntry')
            && dealerEntry().then(module => module.registerDealerDevelopmentEntry(Alpine)),
        uses('dndDocuments')
            && import('./ui/dnd-documents').then(module => module.registerDndDocuments(Alpine)),
        uses('dndReports')
            && import('./ui/dnd-reports').then(module => module.registerDndReports(Alpine)),
        uses('companyDocumentPreview', 'companyFolderView', 'plCompanyDocsIndex')
            && import('./ui/permits-licenses-prototype').then(module => module.registerPermitsLicensesPrototype(Alpine)),
        uses('sitePermitsWorkspace')
            && import('./ui/site-permits-workspace').then(module => module.registerSitePermitsWorkspace(Alpine)),
        uses('salesSupportLtoApplication', 'ltoItem')
            && import('./ui/sales-support-lto-application').then(module => module.registerSalesSupportLtoApplication(Alpine)),
        uses('inventoryWorksheet')
            && import('./ui/inventory-worksheet').then(module => module.registerInventoryWorksheet(Alpine)),
    ]);

    Alpine.data('directoryRange', directoryRange);
    Alpine.directive('prefetch-dealer', link => prefetchOnIntent(link, dealerEntry));
    Alpine.start();
    initWorkspaceResize();
    initDocumentReads();
    initDndReads();
    initUsersAndRoles();
    initUiDialogs();
    initUiPrimitives();
    initPageFilters();
    initClickableRows();
    initDocumentRequestPreviews();
    initAuditLogs();
}

start();

document.addEventListener('click', (event) => {
    const field = event.target;
    if (event.defaultPrevented || !event.isTrusted || !(field instanceof HTMLInputElement)
        || !field.matches('input[type="date"]:enabled') || field.readOnly || !field.showPicker) {
        return;
    }

    try {
        field.showPicker();
        event.preventDefault();
    } catch (error) {
        // Let the browser handle the click when it restricts programmatic pickers.
        if (!(error instanceof DOMException)) throw error;
    }
});
