import './bootstrap';
import { initUiDialogs } from './ui/dialog';
import { initPageFilters } from './ui/page-filters';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();
initUiDialogs();
initPageFilters();
