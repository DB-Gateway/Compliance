export function observeSection(section, mount, Observer = globalThis.IntersectionObserver) {
    if (!Observer) {
        mount();
        return;
    }
    let mounted = false;
    const observer = new Observer(entries => {
        if (mounted || !entries.some(entry => entry.isIntersecting)) return;
        mounted = true;
        observer.disconnect();
        mount();
    }, { rootMargin: '400px 0px' });
    observer.observe(section);
    return () => observer.disconnect();
}

// Warm only the static module. A dealer page GET can acknowledge a notification.
export function prefetchOnIntent(link, load, connection = globalThis.navigator?.connection) {
    if (!link || connection?.saveData || /2g/.test(connection?.effectiveType ?? '')) return;
    let started = false;
    let timer;
    const warm = () => {
        if (started || link.isConnected === false) return;
        started = true;
        load().catch(() => { started = false; });
    };
    link.addEventListener('focus', warm);
    link.addEventListener('pointerenter', () => { timer = setTimeout(warm, 150); });
    link.addEventListener('pointerleave', () => clearTimeout(timer));
}
