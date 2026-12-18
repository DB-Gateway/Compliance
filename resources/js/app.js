import './bootstrap';
import './ui/desktop-notifications';
import { initUiDialogs } from './ui/dialog';
import { initPageFilters } from './ui/page-filters';
import { initClickableRows } from './ui/clickable-rows';
import { registerDealerReport } from './ui/dealer-report';
import { initDocumentRequestPreviews } from './ui/document-request-previews';
import { initDocumentReads } from './ui/document-reads';
import { initDndReads } from './ui/dnd-reads';
import { initAuditLogs } from './ui/audit-logs';
import { initUsersAndRoles } from './ui/users-and-roles';
import { registerNotificationToast } from './ui/notification-toast';
import { registerDealerDevelopmentCompleted } from './ui/dealer-development-completed';
import { registerDealerDevelopmentEntry } from './ui/dealer-development-entry';
import { initWorkspaceResize } from './ui/workspace-resize';
import { registerPermitsLicensesPrototype } from './ui/permits-licenses-prototype';
import { registerSitePermitsWorkspace } from './ui/site-permits-workspace';
import { registerSalesSupportLtoApplication } from './ui/sales-support-lto-application';
import { registerInventoryWorksheet } from './ui/inventory-worksheet';

import Alpine from 'alpinejs';

window.Alpine = Alpine;
registerDealerReport(Alpine);
registerNotificationToast(Alpine);
registerDealerDevelopmentCompleted(Alpine);
registerDealerDevelopmentEntry(Alpine);
registerPermitsLicensesPrototype(Alpine);
registerSitePermitsWorkspace(Alpine);
registerSalesSupportLtoApplication(Alpine);
registerInventoryWorksheet(Alpine);

Alpine.start();
initWorkspaceResize();
initDocumentReads();
initDndReads();
initUsersAndRoles();
initUiDialogs();
initPageFilters();
initClickableRows();
initDocumentRequestPreviews();
initAuditLogs();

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
