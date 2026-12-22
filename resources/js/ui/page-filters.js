import { connectionNotice } from './workspace-feedback.js';

const regionSelector = '[data-filter-region]';

const dateFormats = new Map();

export function directoryRange(period, from, to) {
    return {
        period, from, to, start: '', end: '',
        formatDealerDate(value, month = 'long') {
            if (!value) return '';
            if (!dateFormats.has(month)) {
                dateFormats.set(month, new Intl.DateTimeFormat('en-US', { month, day: 'numeric', year: 'numeric' }));
            }
            return dateFormats.get(month).format(new Date(value + 'T00:00:00'));
        },
        openRange() {
            this.start = this.from;
            this.end = this.to;
            this.$refs.range.showModal();
        },
    };
}
const controlSelector = 'a[href], button, input:not([type="hidden"]), select, textarea';

function controlKey(control) {
    return [
        control.tagName,
        control.id,
        control.getAttribute('name'),
        control.getAttribute('aria-label') || control.textContent.trim(),
    ].join('|');
}

export function initPageFilters() {
    let pending;
    let displayedUrl = new URL(window.location.href);
    const regions = () => [...document.querySelectorAll(regionSelector)];
    const isCurrentPage = (url) => url.origin === displayedUrl.origin && url.pathname === displayedUrl.pathname;
    if (!regions().length) return;

    const status = document.createElement('div');
    status.className = 'sr-only';
    status.setAttribute('role', 'status');
    document.body.append(status);

    async function update(url, { fromHistory = false, trigger } = {}) {
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        const current = regions();
        status.className = 'sr-only';
        current.forEach((region) => region.setAttribute('aria-busy', 'true'));
        status.textContent = 'Updating results';
        const slow = setTimeout(() => {
            if (pending !== controller || !document.getElementById('gw-feedback')) return;
            status.textContent = 'Results are taking longer than usual.';
            status.className = 'gw-save-note is-slow';
        }, 8000);

        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html', 'X-Gateway-Filter': 'regions' },
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok || !isCurrentPage(new URL(response.url))) {
                throw new Error('Filter response is unavailable');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (controller.signal.aborted) return;

            const incoming = new Map([...page.querySelectorAll(regionSelector)]
                .map((region) => [region.dataset.filterRegion, region]));
            const replacements = current.map((region) => incoming.get(region.dataset.filterRegion));
            if (incoming.size !== current.length || replacements.some((region) => !region)) {
                throw new Error('Filter results are unavailable');
            }

            const active = document.activeElement;
            const focusedIndex = current.findIndex((region) => region.contains(active));
            const bodyFocused = active === document.body;
            const triggerIndex = bodyFocused ? current.findIndex((region) => region.contains(trigger)) : -1;
            const focusIndex = focusedIndex === -1 ? triggerIndex : focusedIndex;
            const focusKey = focusIndex === -1 ? null : controlKey(focusedIndex === -1 ? trigger : active);

            if (!fromHistory && url.href !== window.location.href) {
                history.pushState(null, '', url);
            }
            current.forEach((region, index) => region.replaceWith(replacements[index]));
            displayedUrl = url;
            status.textContent = 'Results updated';

            if (focusKey !== null) {
                const region = replacements[focusIndex];
                const matchingControl = [...region.querySelectorAll(controlSelector)]
                    .find((control) => controlKey(control) === focusKey);
                if (matchingControl) {
                    matchingControl.focus({ preventScroll: true });
                } else {
                    region.tabIndex = -1;
                    region.focus({ preventScroll: true });
                }
            }
        } catch (error) {
            if (!controller.signal.aborted) {
                if (error instanceof TypeError && document.getElementById('gw-feedback')) {
                    if (fromHistory) history.replaceState(null, '', displayedUrl);
                    status.textContent = 'Results could not be updated.';
                    connectionNotice('Couldn’t refresh results. Check your connection and apply the filters again.');
                    return;
                }
                if (fromHistory) window.location.reload();
                else window.location.assign(url);
            }
        } finally {
            clearTimeout(slow);
            if (pending === controller) {
                pending = undefined;
                status.className = 'sr-only';
                current.forEach((region) => region.removeAttribute('aria-busy'));
            }
        }
    }

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link?.closest(regionSelector) || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;

        const url = new URL(link.href);
        if (!isCurrentPage(url) || url.hash || (!url.search && !displayedUrl.search)) return;
        event.preventDefault();
        void update(url, { trigger: link });
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        const submitter = event.submitter;
        const method = submitter?.getAttribute('formmethod') || form.method;
        const target = submitter?.getAttribute('formtarget') || form.target;
        if (event.defaultPrevented || !form.closest(regionSelector) || method.toLowerCase() !== 'get' || (target && target !== '_self')) return;

        const url = new URL(submitter?.getAttribute('formaction') || form.action, document.baseURI);
        if (!isCurrentPage(url) || url.hash) return;
        url.search = new URLSearchParams(new FormData(form, submitter)).toString();
        event.preventDefault();
        void update(url, { trigger: submitter });
    });

    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);
        if (isCurrentPage(url) && regions().length && url.href !== displayedUrl.href) {
            void update(url, { fromHistory: true });
        } else {
            pending?.abort();
            pending = undefined;
            status.className = 'sr-only';
            regions().forEach((region) => region.removeAttribute('aria-busy'));
            status.textContent = '';
        }
    });
}
