import './bootstrap';
import { initUiDialogs } from './ui/dialog';
import { initPageFilters } from './ui/page-filters';
import { registerDealerDevelopmentEntry } from './ui/dealer-development-entry';

import Alpine from 'alpinejs';

window.Alpine = Alpine;
registerDealerDevelopmentEntry(Alpine);

Alpine.start();
initUiDialogs();
initPageFilters();
