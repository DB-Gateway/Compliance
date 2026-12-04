import './bootstrap';
import { initUiDialogs } from './ui/dialog';
import { initPageFilters } from './ui/page-filters';
import { initClickableRows } from './ui/clickable-rows';
import { initAuditLogs } from './ui/audit-logs';
import { registerDealerDevelopmentCompleted } from './ui/dealer-development-completed';
import { registerDealerDevelopmentEntry } from './ui/dealer-development-entry';
import { registerPermitsLicensesPrototype } from './ui/permits-licenses-prototype';
import { registerSitePermitsWorkspace } from './ui/site-permits-workspace';
import { registerSalesSupportLtoApplication } from './ui/sales-support-lto-application';

import Alpine from 'alpinejs';

window.Alpine = Alpine;
registerDealerDevelopmentCompleted(Alpine);
registerDealerDevelopmentEntry(Alpine);
registerPermitsLicensesPrototype(Alpine);
registerSitePermitsWorkspace(Alpine);
registerSalesSupportLtoApplication(Alpine);

Alpine.start();
initUiDialogs();
initPageFilters();
initClickableRows();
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
