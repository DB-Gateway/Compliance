const selector = '[data-dnd-file], [data-dnd-expiry]';
const keyOf = el => el.dataset.dndFile ? 'file:' + el.dataset.dndFile : 'lease:' + el.dataset.dndExpiry;

export function initDndReads() {
    if (!document.querySelector('[data-dnd-record]')) return;

    const pending = new Map();
    const timers = new Map();
    const observed = new Map();
    const active = () => document.visibilityState === 'visible';

    async function send(item) {
        if (item.sending || item.remaining.size || !active()) return;
        item.sending = true;
        try {
            const response = await fetch(item.url, {
                method: 'POST', keepalive: true,
                headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ document_version: item.version }),
            });
            if (response.ok || [404, 409].includes(response.status)) {
                if (pending.get(item.url) === item) pending.delete(item.url);
                document.dispatchEvent(new Event('notifications:refresh'));
            }
        } catch {
            // The next bell poll retries an acknowledged but unsent read.
        } finally {
            item.sending = false;
        }
    }

    function acknowledge(el, key) {
        if (!active() || !el.isConnected || !el.matches(selector) || keyOf(el) !== key) return;
        for (const item of pending.values()) {
            if (item.remaining.delete(key)) send(item);
        }
    }

    function cancel(el) {
        clearTimeout(timers.get(el));
        timers.delete(el);
    }

    const observer = new IntersectionObserver(entries => {
        for (const { target, intersectionRatio } of entries) {
            cancel(target);
            const key = observed.get(target);
            if (key && active() && intersectionRatio >= 0.5) {
                timers.set(target, setTimeout(() => acknowledge(target, key), 1000));
            }
        }
    }, { threshold: 0.5 });

    function sync() {
        const needed = new Set([...pending.values()].flatMap(item => [...item.remaining]));
        for (const [el, key] of observed) {
            if (!active() || !el.isConnected || !el.matches(selector) || keyOf(el) !== key || !needed.has(key)) {
                cancel(el);
                observer.unobserve(el);
                observed.delete(el);
            }
        }
        if (!active() || !needed.size) return;
        for (const el of document.querySelectorAll(selector)) {
            if (!observed.has(el) && needed.has(keyOf(el))) {
                observed.set(el, keyOf(el));
                observer.observe(el);
            }
        }
    }

    function reconcile(reads, live) {
        if (!Array.isArray(reads)) return;
        const urls = new Set(reads.map(read => read.url));
        for (const url of pending.keys()) if (!urls.has(url)) pending.delete(url);
        let reload = false;
        for (const read of reads) {
            const current = pending.get(read.url);
            if (current?.version === read.version) {
                send(current);
                continue;
            }
            const keys = read.ids?.map(id => 'file:' + id) ?? ['lease:' + read.expiry];
            pending.set(read.url, { ...read, remaining: new Set(keys) });
            if (read.ids) reload = true;
        }
        if (live && reload) window.dispatchEvent(new Event('dnd:reload-files'));
        sync();
    }

    document.addEventListener('click', event => {
        const row = event.target.closest('button, a[href], [data-dnd-directory] [data-dnd-file]')?.closest('[data-dnd-file]');
        if (row) acknowledge(row, keyOf(row));
    }, true);
    document.addEventListener('visibilitychange', sync);
    document.addEventListener('dnd:reads', event => reconcile(event.detail, true));
    const changes = new MutationObserver(sync);
    for (const root of document.querySelectorAll('#part-d-other-documents, #section-lease-details, [data-dnd-directory]')) {
        changes.observe(root, {
            childList: true, subtree: true, attributes: true,
            attributeFilter: ['data-dnd-file', 'data-dnd-expiry'],
        });
    }
    reconcile([...document.querySelectorAll('[data-dnd-read]')].map(el => JSON.parse(el.dataset.payload)), false);
}
