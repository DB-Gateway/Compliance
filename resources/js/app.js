import './bootstrap';
import { initUiDialogs } from './ui/dialog';
import { initPageFilters } from './ui/page-filters';
import { initClickableRows } from './ui/clickable-rows';
import { registerDealerDevelopmentEntry } from './ui/dealer-development-entry';
import { registerPermitsLicensesPrototype } from './ui/permits-licenses-prototype';
import { registerSitePermitsWorkspace } from './ui/site-permits-workspace';

import Alpine from 'alpinejs';

window.Alpine = Alpine;
registerDealerDevelopmentEntry(Alpine);
registerPermitsLicensesPrototype(Alpine);
registerSitePermitsWorkspace(Alpine);

Alpine.start();
initUiDialogs();
initPageFilters();
initClickableRows();
